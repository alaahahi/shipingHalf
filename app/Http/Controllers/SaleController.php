<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $search = trim($filters['search'] ?? '');
        $summary = Vehicle::query()->where('status', 'sold')->selectRaw(
            'COUNT(*) as sales_count, COALESCE(SUM(sale_price), 0) as revenue, COALESCE(SUM(purchase_price + direct_expenses + container_cost + road_cost + penalties), 0) as total_cost',
        )->first();
        $collected = DB::table('vehicle_sale_payments')
            ->join('vehicles', 'vehicles.id', '=', 'vehicle_sale_payments.vehicle_id')
            ->where('vehicles.status', 'sold')
            ->sum('vehicle_sale_payments.amount');

        return Inertia::render('Sales/Index', [
            'sales' => Vehicle::query()
                ->where('status', 'sold')
                ->with(['trader:id,name,phone', 'container:id,container_no,bill_of_lading', 'roadShipment:id,reference,carrier_name,truck_plate,driver_name', 'salePayments'])
                ->withSum('salePayments', 'amount')
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('vin', 'like', "%{$search}%")
                    ->orWhere('stock_no', 'like', "%{$search}%")
                    ->orWhere('buyer_name', 'like', "%{$search}%")
                    ->orWhere('buyer_phone', 'like', "%{$search}%")
                    ->orWhere('make', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")))
                ->orderByDesc('sold_at')->orderByDesc('id')->paginate(30)->withQueryString(),
            'filters' => ['search' => $search],
            'summary' => [
                'sales_count' => (int) ($summary->sales_count ?? 0),
                'revenue' => (float) ($summary->revenue ?? 0),
                'total_cost' => (float) ($summary->total_cost ?? 0),
                'profit' => (float) ($summary->revenue ?? 0) - (float) ($summary->total_cost ?? 0),
                'collected' => (float) $collected,
                'remaining' => max(0, (float) ($summary->revenue ?? 0) - (float) $collected),
            ],
        ]);
    }

    public function sell(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'sale_price' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'sold_at' => ['required', 'date'],
            'buyer_name' => ['required', 'string', 'max:180'],
            'buyer_phone' => ['nullable', 'string', 'max:50'],
            'sale_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($vehicle, $data) {
            $lockedVehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $collected = (float) $lockedVehicle->salePayments()->sum('amount');
            if ((float) $data['sale_price'] < $collected) {
                throw ValidationException::withMessages(['sale_price' => 'لا يمكن تخفيض سعر البيع عن مجموع الأقساط المستلمة.']);
            }
            $lockedVehicle->update($data + ['status' => 'sold']);
        });

        return back()->with('success', 'تم حفظ البيع وحساب الربح بعد احتساب تكلفة النقل.');
    }

    public function addPayment(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'paid_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($vehicle, $data) {
            $lockedVehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            if ($lockedVehicle->status !== 'sold' || ! $lockedVehicle->sale_price) {
                throw ValidationException::withMessages(['amount' => 'سجّل بيانات البيع أولاً قبل إضافة الأقساط.']);
            }
            $collected = (float) $lockedVehicle->salePayments()->sum('amount');
            if ($collected + (float) $data['amount'] > (float) $lockedVehicle->sale_price + 0.00001) {
                throw ValidationException::withMessages(['amount' => 'قيمة القسط تتجاوز المبلغ المتبقي على السيارة.']);
            }
            $lockedVehicle->salePayments()->create($data);
        });

        return back()->with('success', 'تم تسجيل القسط.');
    }
}
