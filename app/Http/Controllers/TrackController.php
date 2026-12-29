<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\ImageKitService;
use App\Services\TrackingAdmins;
use App\Services\TrackingPhone;
use App\Services\TrackingActivity;
use App\Services\VehicleSearch;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TrackController extends Controller
{
    public function index()
    {
        return Inertia::render('Track/Index');
    }

    public function activity(Request $request, TrackingActivity $activity)
    {
        $data = $request->validate([
            'token' => 'required|string|max:4096',
            'event' => ['required', \Illuminate\Validation\Rule::in(array_keys(TrackingActivity::EVENTS))],
            'query' => 'nullable|string|max:100', 'results' => 'integer|min:0|max:1000000',
            'vehicle_id' => 'integer|min:1', 'attachment_id' => 'integer|min:1',
            'position' => 'numeric|min:0|max:999999', 'watched' => 'numeric|min:0|max:999999',
            'location' => 'string|max:150',
        ]);
        $context = $activity->context($request);
        if (isset($data['vehicle_id'])) {
            $vehicle = Vehicle::with(['trader', 'consigneeTrader'])->findOrFail($data['vehicle_id']);
            if (!$context['admin']) {
                $phones = array_merge($vehicle->trader?->phones() ?? [], $vehicle->consigneeTrader?->phones() ?? []);
                abort_unless(in_array($context['phone'], array_map([TrackingPhone::class, 'normalize'], $phones), true), 403);
            }
            $data['vin'] = $vehicle->vin;
            if (isset($data['attachment_id'])) {
                $data['file'] = $vehicle->attachments()->findOrFail($data['attachment_id'])->original_name;
            }
        }
        $event = $data['event'];
        unset($data['token'], $data['event']);
        $activity->write($context, TrackingActivity::EVENTS[$event], $data);
        return response()->noContent();
    }

    public function recent(Request $request, TrackingActivity $activity)
    {
        return response()->json($activity->recent($request->boolean('all')))->header('Cache-Control', 'no-store');
    }

    public function history(Request $request, TrackingActivity $activity)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:40', 'page' => 'required|integer|min:1|max:100000',
            'date' => 'nullable|date_format:Y-m-d', 'query' => 'nullable|string|max:100',
            'kind' => 'nullable|in:search,video,image,location',
        ]);
        $number = TrackingPhone::normalize($data['phone']);
        abort_unless($number && is_file($activity->path($number)), 404);
        return response()->json($activity->history($number, $data))->header('Cache-Control', 'no-store');
    }

    public function resetLog(Request $request, TrackingActivity $activity)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^[1-9][0-9]{6,14}$/D'],
            'bytes' => ['required', 'integer', 'min:1'],
        ]);
        $activity->resetLog($data['phone'], (int) $data['bytes']);
        return response()->noContent();
    }

    public function download(Request $request, TrackingActivity $activity)
    {
        $phone = TrackingPhone::normalize($request->validate(['phone' => 'required|string|max:40'])['phone']);
        abort_unless($phone && is_file($activity->path($phone)), 404);
        return response()->download($activity->path($phone), $phone.'.txt', ['Cache-Control' => 'private, no-store']);
    }

    public function lookup(Request $request, TrackingAdmins $admins, VehicleSearch $searcher, TrackingActivity $activity)
    {
        $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'query' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        $number = TrackingPhone::normalize($request->phone);
        if (!$number) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => 'أدخل الرقم كاملًا مع رمز البلد، أو رقم موبايل عراقي محلي.']);
        }
        $admin = $admins->matches($number);
        // Only an admin phone may search beyond its own cars.
        $query = $admin ? trim((string) $request->input('query')) : '';

        $traders = Trader::select('id', 'name', 'phone', 'phone2')->toBase()->cursor()
            ->filter(fn ($t) => TrackingPhone::normalize($t->phone) === $number || TrackingPhone::normalize($t->phone2) === $number)
            ->collect();
        $traderIds = $traders->pluck('id');

        if (! $admin && $traderIds->isEmpty()) {
            return Inertia::render('Track/Index', [
                'vehicles' => [],
                'searched' => true,
                'notFound' => true,
                'admin' => false,
                'query' => '',
            ]);
        }

        $location = $admin ? $request->integer('location') : 0;
        $status = $admin ? (string) $request->input('status') : '';
        $scope = Vehicle::query()
            ->when($location, fn ($q) => $q->where('vehicle_location_id', $location))
            ->when($status !== '', fn ($q) => $q->where('status', $status));
        $found = $query === '' ? null : array_slice($searcher->ids($query, $scope) ?? [], 0, 50);

        $vehicles = $scope->with([
            'location', 'attachments', 'trader:id,name', 'container:id,container_no',
            'locationHistory' => fn ($history) => $history
                ->with(['fromLocation:id,name_ar', 'toLocation:id,name_ar'])
                ->latest('changed_at')->latest('id'),
        ])
            ->whereNull('deleted_at')
            ->when(!$admin, fn ($vehicles) => $vehicles->where(
                fn ($own) => $own->whereIn('trader_id', $traderIds)->orWhereIn('consignee_trader_id', $traderIds)
            ))
            ->when($found !== null, fn ($vehicles) => $vehicles->whereIn('id', $found))
            ->when($admin, fn ($vehicles) => $vehicles->limit(50))
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->map(fn ($v) => [
                'trader'   => $admin ? $v->trader?->name : null,
                'status' => $admin && !in_array($v->status, ['purchased', 'in_container'], true) ? $v->status : null,
                'id'       => $v->id,
                'stock_no' => $v->stock_no,
                'container_no' => $v->container?->container_no,
                'vin'      => $v->vin,
                'make'     => $v->make,
                'model'    => $v->model,
                'year'     => $v->year,
                'color'    => $v->color,
                'location_history' => $v->locationHistory->map(fn ($movement) => [
                    'id' => $movement->id,
                    'from' => $movement->fromLocation?->name_ar,
                    'to' => $movement->toLocation?->name_ar,
                    'time' => $movement->changed_at->timezone('Asia/Baghdad')->format('d/m/Y H:i'),
                ])->values(),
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

        $name = $traders->count() === 1 ? $traders->first()->name : ($admin ? 'الإدارة' : 'ملف التتبّع');
        return Inertia::render('Track/Index', [
            'activityToken' => $activity->start($request, $number, $name, $admin, $vehicles->count()),
            'locations' => $admin ? VehicleLocation::orderBy('sort_order')->get(['id','name_ar']) : [],
            'statuses' => $admin ? Vehicle::whereNotIn('status', ['purchased', 'in_container'])->distinct()->orderBy('status')->pluck('status') : [],
            'filters' => ['location' => $location ? (string) $location : '', 'status' => $status],
            'vehicles' => $vehicles,
            'searched' => true,
            'notFound' => false,
            'admin' => $admin,
            'profileName' => $name,
            'profilePhone' => $request->phone,
            'query' => $query,
        ]);
    }
}


