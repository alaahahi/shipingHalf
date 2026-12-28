<?php

namespace App\Http\Controllers;

use App\Models\Garage;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GarageController extends Controller
{
    /** Statistics per garage, and the cars of the chosen one. */
    public function index(Request $request)
    {
        $selected = (string) $request->query('garage', '');
        $counts = $this->inGarageLocations()->selectRaw('garage_id, count(*) as total')->groupBy('garage_id')->pluck('total', 'garage_id');

        $vehicles = $this->inGarageLocations()
            ->when($selected === 'none', fn ($cars) => $cars->whereNull('garage_id'))
            ->when(ctype_digit($selected), fn ($cars) => $cars->where('garage_id', (int) $selected))
            ->with(['trader:id,name', 'consigneeTrader:id,name', 'location', 'container:id,container_no', 'locationHistory' => fn ($history) => $history->latest('changed_at')->latest('id')])
            ->latest()
            ->get()
            ->map(fn (Vehicle $vehicle) => [
                'id' => $vehicle->id, 'vin' => $vehicle->vin, 'stock_no' => $vehicle->stock_no,
                'make' => $vehicle->make, 'model' => $vehicle->model, 'year' => $vehicle->year, 'color' => $vehicle->color,
                'garage_id' => $vehicle->garage_id, 'location' => $vehicle->location,
                'trader' => $vehicle->trader?->name, 'consignee' => $vehicle->consigneeTrader?->name ?? $vehicle->consignee_name,
                'container_no' => $vehicle->container?->container_no,
                // When it got to where it is now.
                'arrived_at' => $vehicle->locationHistory->firstWhere('to_location_id', $vehicle->vehicle_location_id)?->changed_at?->format('Y-m-d'),
            ]);

        return Inertia::render('Garages/Index', [
            'garages' => Garage::choices()->map(fn (Garage $garage) => [
                'id' => $garage->id, 'name' => $garage->name, 'enabled' => $garage->enabled, 'count' => (int) ($counts[$garage->id] ?? 0),
            ])->values(),
            'unassigned' => (int) ($counts[''] ?? 0),
            'total' => (int) $counts->sum(),
            'selected' => $selected,
            'vehicles' => $vehicles,
        ]);
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'vehicle_ids' => ['required', 'array', 'min:1'],
            'vehicle_ids.*' => ['integer', 'distinct'],
            'garage_id' => ['nullable', 'integer', Rule::exists('garages', 'id')->where('enabled', true)],
        ]);

        $vehicles = $this->inGarageLocations()->whereIn('id', $data['vehicle_ids']);
        if ((clone $vehicles)->count() !== count($data['vehicle_ids'])) {
            throw ValidationException::withMessages(['vehicle_ids' => 'اختيار الكراج متاح فقط للسيارات الواصلة إلى أربيل.']);
        }
        $vehicles->update(['garage_id' => $data['garage_id'] ?? null]);

        return back()->with('success', 'تم تحديث الكراج.');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:garages,name']]);
        Garage::create($data + ['sort_order' => (int) Garage::max('sort_order') + 1]);

        return back()->with('success', 'تمت إضافة الكراج.');
    }

    public function update(Request $request, Garage $garage)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('garages', 'name')->ignore($garage->id)]]);
        $garage->update($data + ['enabled' => $request->boolean('enabled')]);

        return back()->with('success', 'تم تحديث الكراج.');
    }

    /** Cars that are now at a location where garages are used. */
    private function inGarageLocations(): Builder
    {
        return Vehicle::query()->whereHas('location', fn (Builder $location) => $location->where('has_garage', true));
    }
}
