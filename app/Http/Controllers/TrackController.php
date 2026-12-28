<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Services\ImageKitService;
use App\Services\TrackingAdmins;
use App\Services\VehicleSearch;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TrackController extends Controller
{
    public function index()
    {
        return Inertia::render('Track/Index');
    }

    public function lookup(Request $request, TrackingAdmins $admins, VehicleSearch $searcher)
    {
        $request->validate([
            'phone_last10' => ['required', 'string', 'regex:/^\d{10,11}$/'],
            'query' => ['nullable', 'string', 'max:100'],
        ]);

        $last10 = substr($request->phone_last10, -10);
        $admin = $admins->matches($last10);
        // Only an admin phone may search beyond its own cars.
        $query = $admin ? trim((string) $request->input('query')) : '';

        // Strip spaces/dashes from raw phone col before LIKE — phones may be stored un-normalized
        $traderIds = Trader::where(function ($traders) use ($last10) {
            foreach (['phone', 'phone2'] as $column) {
                $traders->orWhereRaw("REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$last10}"]);
            }
        })->pluck('id');

        if (! $admin && $traderIds->isEmpty()) {
            return Inertia::render('Track/Index', [
                'vehicles' => [],
                'searched' => true,
                'notFound' => true,
                'admin' => false,
                'query' => '',
            ]);
        }

        $found = $query === '' ? null : array_slice($searcher->ids($query, Vehicle::query()) ?? [], 0, 50);

        $vehicles = Vehicle::with(['location', 'attachments', 'trader:id,name'])
            ->whereNull('deleted_at')
            ->when(
                $found === null,
                fn ($vehicles) => $vehicles->where(fn ($own) => $own->whereIn('trader_id', $traderIds)->orWhereIn('consignee_trader_id', $traderIds)),
                fn ($vehicles) => $vehicles->whereIn('id', $found),
            )
            ->latest()
            ->get()
            ->map(fn ($v) => [
                'trader'   => $admin ? $v->trader?->name : null,
                'id'       => $v->id,
                'stock_no' => $v->stock_no,
                'vin'      => $v->vin,
                'make'     => $v->make,
                'model'    => $v->model,
                'year'     => $v->year,
                'color'    => $v->color,
                'location' => $v->location ? [
                    'name_ar'   => $v->location->name_ar,
                    'latitude'  => $v->location->latitude ? (float) $v->location->latitude : null,
                    'longitude' => $v->location->longitude ? (float) $v->location->longitude : null,
                    'color'     => $v->location->color,
                ] : null,
                'attachments' => $v->attachments->map(fn ($a) => [
                    'id'            => $a->id,
                    'original_name' => $a->original_name,
                    'mime_type'     => $a->mime_type,
                    'url'           => ImageKitService::deliveryUrl($a->external_url, $a->mime_type) ?? asset("storage/{$a->path}"),
                ])->values(),
            ]);

        return Inertia::render('Track/Index', [
            'vehicles' => $vehicles,
            'searched' => true,
            'notFound' => false,
            'admin' => $admin,
            'query' => $query,
        ]);
    }
}


