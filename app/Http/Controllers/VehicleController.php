<?php

namespace App\Http\Controllers;

use App\Models\Garage;
use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'location' => ['nullable', 'integer', 'exists:vehicle_locations,id'], 'source' => ['nullable', 'string', 'max:150'], 'approval' => ['nullable', 'in:approved,pending'], 'status' => ['nullable', 'string', 'max:50'], 'moved_from' => ['nullable', 'date_format:Y-m-d'], 'moved_to' => ['nullable', 'date_format:Y-m-d']]);
        $vehicles = Vehicle::with(['trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading', 'roadShipment:id,reference,carrier_name,truck_plate,driver_name,driver_phone'])
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->matchingSearch($search))
            ->when($filters['location'] ?? null, fn ($q, $location) => $q->where('vehicle_location_id', $location))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when(($filters['approval'] ?? null) === 'approved', fn ($q) => $q->whereNotNull('delivery_approved_at'))
            ->when(($filters['approval'] ?? null) === 'pending', fn ($q) => $q->whereNull('delivery_approved_at'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->locationChangedBetween($filters['moved_from'] ?? null, $filters['moved_to'] ?? null)
            ->latest()->paginate(15)->withQueryString();

        return Inertia::render('Vehicles/Index', ['garages' => Garage::choices(), 'vehicles' => $vehicles, 'traders' => Trader::orderBy('name')->get(['id', 'name']), 'companies' => Trader::where('type', 'company')->orderBy('name')->get(['id', 'name', 'phone']), 'vehicleLocations' => VehicleLocation::where('enabled', true)->orderBy('sort_order')->get(), 'sources' => Vehicle::whereNotNull('source')->distinct()->orderBy('source')->pluck('source'), 'filters' => $filters]);
    }

    public function bulkUpdateLocation(Request $request)
    {
        $data = $request->validate(['vehicle_ids' => ['required', 'array', 'min:1'], 'vehicle_ids.*' => ['required', 'integer', 'distinct', 'exists:vehicles,id'], 'vehicle_location_id' => ['required', VehicleLocation::selectable()]]);
        $vehicles = Vehicle::whereIn('id', $data['vehicle_ids'])->get();
        $changedIds = [];
        foreach ($vehicles as $vehicle) {
            if ((int) $vehicle->vehicle_location_id === (int) $data['vehicle_location_id']) continue;
            $changedIds[] = $vehicle->id;
            $vehicle->locationHistory()->create(['from_location_id' => $vehicle->vehicle_location_id, 'to_location_id' => $data['vehicle_location_id'], 'note' => 'تحديث موقع جماعي', 'changed_at' => now()]);
            $vehicle->update(['vehicle_location_id' => $data['vehicle_location_id']]);
        }
        return back()->with('location_changes', $changedIds)->with('success', 'تم تحديث موقع السيارات المحددة.');
    }

    public function store(Request $request)
    {
        $request->merge([
            'vin' => strtoupper(trim((string) $request->vin)),
            'stock_no' => filled($request->stock_no) ? trim((string) $request->stock_no) : null,
        ]);
        $data = $request->validate([
            'stock_no' => ['required', 'string', 'max:50', 'unique:vehicles'], 'vin' => ['required', 'string', 'min:11', 'max:17', 'regex:/^[A-HJ-NPR-Z0-9]+$/', 'unique:vehicles'],
            'trader_id' => ['nullable', 'exists:traders,id'], 'source' => ['nullable', 'string', 'max:150'], 'make' => ['required', 'string', 'max:80'], 'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1900,2100'], 'color' => ['nullable', 'string', 'max:50'], 'purchase_price' => ['required', 'numeric', 'min:0'],
            'lot_no' => ['nullable', 'string', 'max:80'], 'purchased_at' => ['nullable', 'date'],
            'entry_date' => ['nullable', 'date'], 'container_opened_date' => ['nullable', 'date'],
            'border_arrival_date' => ['nullable', 'date'], 'arrival_date' => ['nullable', 'date'],
        ]);
        $data['trader_id'] ??= Trader::firstOrCreate(['name' => 'غير محدد'], ['opening_balance' => 0])->id;
        $data['source'] = filled($data['source'] ?? null) ? trim($data['source']) : 'إدخال يدوي';
        Vehicle::create($data);

        return back()->with('success', 'تمت إضافة السيارة بنجاح');
    }

    public function updateTrader(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($request->validate(['trader_id' => ['required', 'exists:traders,id']]));

        return back()->with('success', 'تم تعديل صاحب السيارة.');
    }

    public function updateConsigneeTrader(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($request->validate(['consignee_trader_id' => ['nullable', Rule::exists('traders', 'id')->where('type', 'company')]]));

        return back()->with('success', 'تم تعديل الشركة المستلمة.');
    }

    public function updateDeliveryApproval(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'delivery_approved_at' => ['required', 'date'],
            'delivery_approval_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $defaultLocation = VehicleLocation::where('is_delivery_default', true)->first();

        DB::transaction(function () use ($vehicle, $data, $defaultLocation) {
            $vehicle->update($data);

            if ($defaultLocation && (int) $vehicle->vehicle_location_id !== (int) $defaultLocation->id) {
                $vehicle->locationHistory()->create([
                    'from_location_id' => $vehicle->vehicle_location_id,
                    'to_location_id'   => $defaultLocation->id,
                    'note'             => 'تغيير تلقائي عند موافقة التسليم',
                    'changed_at'       => now(),
                ]);
                $vehicle->update(['vehicle_location_id' => $defaultLocation->id]);
            }
        });

        return back()->with('success', 'تم حفظ موافقة التسليم وتحديث موقع السيارة.');
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $request->merge([
            'vin' => strtoupper(trim((string) $request->vin)),
            'stock_no' => filled($request->stock_no) ? trim((string) $request->stock_no) : null,
        ]);
        $data = $request->validate([
            'stock_no' => ['nullable', 'string', 'max:50', Rule::unique('vehicles')->ignore($vehicle->id)],
            'vin' => ['required', 'string', 'min:11', 'max:17', 'regex:/^[A-HJ-NPR-Z0-9]+$/', Rule::unique('vehicles')->ignore($vehicle->id)],
            'trader_id' => ['required', 'exists:traders,id'], 'source' => ['nullable', 'string', 'max:150'], 'make' => ['required', 'string', 'max:80'], 'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1900,2100'], 'color' => ['nullable', 'string', 'max:50'], 'purchase_price' => ['required', 'numeric', 'min:0'],
            'lot_no' => ['nullable', 'string', 'max:80'], 'purchased_at' => ['nullable', 'date'],
            'entry_date' => ['nullable', 'date'], 'container_opened_date' => ['nullable', 'date'],
            'border_arrival_date' => ['nullable', 'date'], 'arrival_date' => ['nullable', 'date'],
        ]);
        $vehicle->update($data);

        return back()->with('success', 'تم تحديث معلومات السيارة.');
    }

    public function destroy(Vehicle $vehicle)
    {
        $vehicle->delete();

        return back()->with('success', 'تم نقل السيارة إلى المحذوفات ويمكن استرجاعها لاحقاً.');
    }

    public function restore(int $vehicle)
    {
        Vehicle::onlyTrashed()->findOrFail($vehicle)->restore();

        return back()->with('success', 'تم استرجاع السيارة بنجاح.');
    }
}
