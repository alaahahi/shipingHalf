<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Services\ImageKitService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TrackController extends Controller
{
    public function index()
    {
        return Inertia::render('Track/Index');
    }

    public function lookup(Request $request)
    {
        $request->validate([
            'phone_last10' => ['required', 'string', 'regex:/^\d{10,11}$/'],
        ]);

        $last10 = substr($request->phone_last10, -10);

        // Strip spaces/dashes from raw phone col before LIKE — phones may be stored un-normalized
        $traderIds = Trader::whereRaw(
            "REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?",
            ["%{$last10}"]
        )->pluck('id');

        if ($traderIds->isEmpty()) {
            return Inertia::render('Track/Index', [
                'vehicles' => [],
                'searched' => true,
                'notFound' => true,
            ]);
        }

        $vehicles = Vehicle::with(['location', 'attachments'])
            ->whereNull('deleted_at')
            ->where(function ($q) use ($traderIds) {
                $q->whereIn('trader_id', $traderIds)
                  ->orWhereIn('consignee_trader_id', $traderIds);
            })
            ->latest()
            ->get()
            ->map(fn ($v) => [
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
        ]);
    }
}


