<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        $vehicles = Vehicle::with(['trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading', 'roadShipment:id,reference,carrier_name,truck_plate,driver_name,driver_phone'])->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q->where('vin', 'like', "%{$search}%")->orWhere('stock_no', 'like', "%{$search}%")->orWhere('make', 'like', "%{$search}%")))->latest()->paginate(15)->withQueryString();

        return Inertia::render('Vehicles/Index', ['vehicles' => $vehicles, 'traders' => Trader::orderBy('name')->get(['id', 'name']), 'companies' => Trader::where('type', 'company')->orderBy('name')->get(['id', 'name', 'phone']), 'filters' => $request->only('search')]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'vin' => strtoupper(trim((string) $request->vin)),
            'stock_no' => trim((string) $request->stock_no),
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
        $vehicle->update($request->validate([
            'delivery_approved_at' => ['required', 'date'],
            'delivery_approval_note' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('success', 'تم حفظ موافقة التسليم.');
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $request->merge([
            'vin' => strtoupper(trim((string) $request->vin)),
            'stock_no' => trim((string) $request->stock_no),
        ]);
        $data = $request->validate([
            'stock_no' => ['required', 'string', 'max:50', Rule::unique('vehicles')->ignore($vehicle->id)],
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
