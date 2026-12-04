<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function search(Request $request)
    {
        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) return response()->json(['vehicles' => []]);

        return response()->json(['vehicles' => Vehicle::with(['trader:id,name', 'location:id,name_ar,name_en'])
            ->where(fn ($builder) => $builder->where('vin', 'like', "%{$query}%")
                ->orWhere('stock_no', 'like', "%{$query}%")
                ->orWhere('lot_no', 'like', "%{$query}%")
                ->orWhere('make', 'like', "%{$query}%")
                ->orWhere('model', 'like', "%{$query}%")
                ->orWhere('color', 'like', "%{$query}%")
                ->orWhereHas('trader', fn ($trader) => $trader->where('name', 'like', "%{$query}%"))
                ->orWhereHas('location', fn ($location) => $location->where('name_ar', 'like', "%{$query}%")->orWhere('name_en', 'like', "%{$query}%")))
            ->latest()->limit(12)->get(['id','stock_no','vin','make','model','year','status','vehicle_location_id','trader_id'])]);
    }

    public function __invoke()
    {
        return Inertia::render('Dashboard', [
            'stats' => [
                'vehicles' => Vehicle::count(),
                'containers' => Container::whereNotIn('status', ['closed'])->count(),
                'traders' => Trader::count(),
                'inventoryCost' => Vehicle::all()->sum(fn ($vehicle) => (float) $vehicle->total_cost),
            ],
            'recentVehicles' => Vehicle::with('trader')->latest()->limit(6)->get(),
        ]);
    }
}
