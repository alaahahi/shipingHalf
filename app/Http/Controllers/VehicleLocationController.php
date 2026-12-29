<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleLocationController extends Controller
{
    public function store(Request $request)
    {
        VehicleLocation::create($this->validated($request));

        return back()->with('success', 'تمت إضافة موقع السيارة.');
    }

    public function update(Request $request, VehicleLocation $vehicleLocation)
    {
        $data = $this->validated($request);

        if ($data['is_delivery_default']) {
            VehicleLocation::where('id', '!=', $vehicleLocation->id)->update(['is_delivery_default' => false]);
        }

        $vehicleLocation->update($data);

        return back()->with('success', 'تم تحديث موقع السيارة.');
    }

    public function change(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate(['vehicle_location_id' => ['required', VehicleLocation::selectable()], 'note' => ['nullable', 'string', 'max:1000']]);
        if ((int) $vehicle->vehicle_location_id === (int) $data['vehicle_location_id']) return back();

        DB::transaction(function () use ($vehicle, $data) {
            $vehicle->locationHistory()->create([
                'from_location_id' => $vehicle->vehicle_location_id,
                'to_location_id' => $data['vehicle_location_id'],
                'note' => $data['note'] ?? null,
                'changed_at' => now(),
            ]);
            $vehicle->update(['vehicle_location_id' => $data['vehicle_location_id']]);
        });

        return back()->with('location_changes', [$vehicle->id])->with('success', 'تم تحديث موقع السيارة وحفظه في السجل.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::notIn(VehicleLocation::RETIRED)], 'name_en' => ['required', 'string', 'max:100'],
            'name_ckb' => ['required', 'string', 'max:100'], 'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['required', 'integer', 'min:0'], 'enabled' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['is_delivery_default'] = $request->boolean('is_delivery_default');
        $data['has_garage'] = $request->boolean('has_garage');

        return $data;
    }
}

