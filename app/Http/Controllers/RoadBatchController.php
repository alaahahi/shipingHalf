<?php

namespace App\Http\Controllers;

use App\Models\RoadBatch;
use App\Models\RoadShipment;
use App\Models\Vehicle;
use App\Services\CrossingLocationResolver;
use App\Services\RoadManifest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoadBatchController extends Controller
{
    public function report(Request $request, RoadManifest $manifest)
    {
        $request->validate(['action'=>'required|in:preview,save,excel','batch_id'=>'nullable|integer']);
        $batch = null;
        if ($request->filled('batch_id')) {
            $batch = RoadBatch::findOrFail($request->batch_id);
            $groups = $batch->groups;
        } else {
            $data = $request->validate([
                'name'=>'required|string|max:240','groups'=>'required|array|list|max:150',
                'groups.*'=>'array:color,rows','groups.*.color'=>'required|in:green,yellow,red,unknown',
                'groups.*.rows'=>'required|array|list|max:6',
                'groups.*.rows.*'=>'array:vehicle,vin,bl,container,crosser',
                'groups.*.rows.*.vehicle'=>'required|string|max:300',
                'groups.*.rows.*.vin'=>'required|string|max:40',
                'groups.*.rows.*.bl'=>'present|nullable|string|max:100',
                'groups.*.rows.*.container'=>'present|nullable|string|max:100',
                'groups.*.rows.*.crosser'=>'present|nullable|string|max:100',
            ]);
            $groups = $data['groups'];
            if ($request->action === 'save') {
                $key = hash('sha256', json_encode(array_map(fn ($g) => [$g['color'],array_column($g['rows'],'vin')],$groups)));
                $batch = RoadBatch::firstOrCreate(['fingerprint'=>$key], ['name'=>$data['name'],'groups'=>$groups]);
                if (!$batch->wasRecentlyCreated && $batch->groups != $groups) {
                    throw ValidationException::withMessages(['groups'=>'توجد دفعة بنفس ترتيب الشواصي والمعابر لكن بيانات الملف مختلفة. راجع الدفعة رقم '.$batch->id.' قبل المتابعة.']);
                }
                $groups = $batch->groups;
            }
        }
        $preview = $manifest->preview($groups,$batch);
        if ($request->action === 'excel') return $manifest->excel($preview);
        return response()->json(['id'=>$batch?->id,'name'=>$batch?->name ?? $request->name,'groups'=>$preview]);
    }

    public function load(Request $request, RoadBatch $batch, RoadManifest $manifest, CrossingLocationResolver $resolver)
    {
        $data = $request->validate([
            'position'=>'required|integer|min:1','driver_name'=>'required|string|max:120',
            'driver_phone'=>'required|string|max:40','truck_plate'=>'nullable|string|max:40','carrier_name'=>'nullable|string|max:120',
        ]);
        $position = (int) $data['position'];
        unset($data['position']);
        $shipment = DB::transaction(function () use ($batch,$manifest,$resolver,$position,$data) {
            $group = $manifest->preview($batch->groups,$batch,true)[$position-1] ?? null;
            if (!$group || !$group['ready']) {
                throw ValidationException::withMessages(['position'=>'النقلة غير جاهزة أو تم تحميلها مسبقاً. أعد المطابقة.']);
            }
            $shipment = RoadShipment::create($data + [
                'reference'=>'B'.$batch->id.'-'.$position,'road_batch_id'=>$batch->id,
                'batch_position'=>$position,'batch_crossing'=>$group['crossing'],'loaded_at'=>now(),
            ]);
            $location = $resolver->resolve($group['crossing']);
            foreach ($group['rows'] as $row) {
                $car = Vehicle::with('location')->where('vin',$row['vin'])->firstOrFail();
                $changes = ['road_shipment_id'=>$shipment->id,'status'=>'road_transport'];
                if ($location && (!$car->location || $car->location->sort_order < $location->sort_order)) {
                    $car->locationHistory()->create(['from_location_id'=>$car->vehicle_location_id,'to_location_id'=>$location->id,
                        'changed_at'=>now(),'note'=>'تحميل من دفعة '.$shipment->reference]);
                    $changes['vehicle_location_id'] = $location->id;
                }
                $car->update($changes);
            }
            return $shipment;
        });
        return response()->json(['id'=>$shipment->id]);
    }
}
