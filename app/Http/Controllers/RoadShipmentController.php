<?php

namespace App\Http\Controllers;

use App\Models\RoadShipment;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\CostAllocationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RoadShipmentController extends Controller
{
    public function index()
    {
        return Inertia::render('RoadShipments/Index', [
            'batches' => \App\Models\RoadBatch::orderByDesc('id')->get(['id','name','created_at']),
            'shipments' => RoadShipment::withCount('vehicles')->withSum('expenses', 'amount')->orderByDesc('id')->paginate(15),
        ]);
    }

    public function store(Request $request)
    {
        $shipment = RoadShipment::create($request->validate([
            'reference' => ['required', 'string', 'max:60', 'unique:road_shipments'],
            'carrier_name' => ['nullable', 'string', 'max:120'], 'truck_plate' => ['nullable', 'string', 'max:40'],
            'driver_name' => ['required', 'string', 'max:120'], 'driver_phone' => ['required', 'string', 'max:40'],
            'loaded_at' => ['nullable', 'date'],
            'arrived_at' => ['nullable', 'date'],
        ]));

        return redirect()->route('road-shipments.show', $shipment)->with('success', 'تم إنشاء النقلة الداخلية.');
    }

    public function show(RoadShipment $roadShipment)
    {
        $roadShipment->load(['vehicles.trader', 'expenses', 'allocations.vehicle']);
        if ($roadShipment->road_batch_id) {
            $batch = \App\Models\RoadBatch::findOrFail($roadShipment->road_batch_id);
            $order = array_flip(array_column($batch->groups[$roadShipment->batch_position - 1]['rows'], 'vin'));
            $roadShipment->setRelation('vehicles', $roadShipment->vehicles->sortBy(fn ($v) => $order[$v->vin] ?? 99)->values());
        }
        $containerId = $roadShipment->vehicles()->whereNotNull('container_id')->value('container_id');

        return Inertia::render('RoadShipments/Show', [
            'shipment' => $roadShipment,
            'availableVehicles' => Vehicle::with('trader')->whereNull('road_shipment_id')->when($containerId, fn ($query) => $query->where('container_id', $containerId), fn ($query) => $query->whereNull('container_id'))->orderBy('stock_no')->get(),
        ]);
    }

    public function update(Request $request, RoadShipment $roadShipment)
    {
        abort_if($roadShipment->allocation_locked_at, 422, 'لا يمكن تعديل النقلة بعد اعتماد التوزيع.');
        $roadShipment->update($request->validate([
            'reference' => ['required', 'string', 'max:60', 'unique:road_shipments,reference,'.$roadShipment->id],
            'carrier_name' => ['nullable', 'string', 'max:120'], 'truck_plate' => ['nullable', 'string', 'max:40'],
            'driver_name' => ['required', 'string', 'max:120'], 'driver_phone' => ['required', 'string', 'max:40'],
            'loaded_at' => ['nullable', 'date'], 'arrived_at' => ['nullable', 'date'],
        ]));

        return back()->with('success', 'تم تحديث معلومات الناقلة والسائق.');
    }

    public function attachVehicle(Request $request, RoadShipment $roadShipment)
    {
        abort_if($roadShipment->allocation_locked_at, 422, 'لا يمكن تعديل النقلة بعد اعتماد التوزيع.');
        if ($roadShipment->vehicles()->count() >= 6) {
            return back()->withErrors(['vehicle_id' => 'الناقلة تستوعب 6 سيارات كحد أقصى.']);
        }
        $data = $request->validate(['vehicle_id' => ['required', 'exists:vehicles,id']]);
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        $shipmentContainer = $roadShipment->vehicles()->whereNotNull('container_id')->value('container_id');
        if ($vehicle->container_id && $shipmentContainer && (int) $vehicle->container_id !== (int) $shipmentContainer) {
            return back()->withErrors(['vehicle_id' => 'لا يمكن جمع سيارات من حاويات مختلفة في نقلة واحدة.']);
        }
        if ($vehicle->container_id && $vehicle->container()->exists() && $vehicle->container->allocation_locked_at === null) {
            return back()->withErrors(['vehicle_id' => 'اعتمد توزيع تكلفة الحاوية أولاً قبل تحميل السيارة على النقلة.']);
        }
        if ($vehicle->road_shipment_id === $roadShipment->id) {
            return back()->with('success', 'السيارة موجودة بالفعل على هذه الناقلة.');
        }
        if ($vehicle->road_shipment_id && $vehicle->road_shipment_id !== $roadShipment->id) {
            return back()->withErrors(['vehicle_id' => 'السيارة مرتبطة بنقلة أخرى.']);
        }
        $location = VehicleLocation::query()->where('enabled', true)->whereRaw('LOWER(name_en) = ?', ['in internal transit'])->first();
        \Illuminate\Support\Facades\DB::transaction(function () use ($vehicle, $roadShipment, $location) {
            if ($location && (int) $vehicle->vehicle_location_id !== (int) $location->id) {
                $vehicle->locationHistory()->create(['from_location_id' => $vehicle->vehicle_location_id, 'to_location_id' => $location->id, 'note' => 'تحميل على النقلة '.$roadShipment->reference, 'changed_at' => now()]);
            }
            $vehicle->update(['road_shipment_id' => $roadShipment->id, 'status' => 'road_transport'] + ($location ? ['vehicle_location_id' => $location->id] : []));
        });

        return back()->with('success', 'تم تحميل السيارة على الناقلة.');
    }

    public function detachVehicle(RoadShipment $roadShipment, Vehicle $vehicle)
    {
        abort_if($roadShipment->allocation_locked_at, 422, 'لا يمكن تعديل النقلة بعد اعتماد التوزيع.');
        abort_unless($vehicle->road_shipment_id === $roadShipment->id, 404);
        $location = VehicleLocation::query()->where('enabled', true)->whereRaw('LOWER(name_en) = ?', ['at port'])->first();
        \Illuminate\Support\Facades\DB::transaction(function () use ($vehicle, $roadShipment, $location) {
            if ($location && (int) $vehicle->vehicle_location_id !== (int) $location->id) {
                $vehicle->locationHistory()->create(['from_location_id' => $vehicle->vehicle_location_id, 'to_location_id' => $location->id, 'note' => 'إنزال من النقلة '.$roadShipment->reference, 'changed_at' => now()]);
            }
            $vehicle->update(['road_shipment_id' => null, 'status' => $vehicle->container_id ? 'in_container' : 'port_arrived'] + ($location ? ['vehicle_location_id' => $location->id] : []));
        });

        return back()->with('success', 'تم إخراج السيارة من الناقلة.');
    }

    public function addExpense(Request $request, RoadShipment $roadShipment)
    {
        abort_if($roadShipment->allocation_locked_at, 422, 'لا يمكن إضافة مصروف بعد اعتماد التوزيع.');
        $roadShipment->expenses()->create($request->validate([
            'category' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01'], 'expense_date' => ['required', 'date'], 'is_penalty' => ['nullable', 'boolean'],
        ]) + ['currency' => $roadShipment->currency]);

        return back()->with('success', 'تمت إضافة تكلفة النقلة.');
    }

    public function allocate(RoadShipment $roadShipment, CostAllocationService $service)
    {
        $service->lock($roadShipment);

        return back()->with('success', 'تم توزيع تكلفة النقل واعتمادها بنجاح.');
    }
}
