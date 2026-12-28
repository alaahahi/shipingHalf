<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\Garage;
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
            ->matchingSearch($query)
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
            'garageStats' => Garage::statistics(),
        ]);
    }
}
