<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Models\VehicleLocation;
use App\Services\VehicleMessageTemplateService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Schema;

class PurchaseController extends Controller
{
    public function index(Request $request, VehicleMessageTemplateService $messageTemplates)
    {
        $search = trim((string) $request->search);

        $showDeleted = $request->boolean('deleted');

        return Inertia::render('Purchases/Index', [
            'purchases' => Inertia::scroll(fn () => Vehicle::query()
                ->when($showDeleted, fn ($query) => $query->onlyTrashed())
                ->with([
                    'trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading', 'attachments' => fn ($files) => $files->latest(), 'messageLogs' => fn ($logs) => $logs->latest('sent_at')->latest('id'),
                    'locationHistory' => fn ($history) => $history->with(['fromLocation', 'toLocation'])->latest('changed_at')->latest('id')->limit(20),
                ])
                ->where('status', 'purchased')
                ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('vin', 'like', "%{$search}%")
                        ->orWhere('stock_no', 'like', "%{$search}%")
                        ->orWhere('lot_no', 'like', "%{$search}%")
                        ->orWhere('make', 'like', "%{$search}%")
                        ->orWhereHas('trader', fn ($trader) => $trader->where('name', 'like', "%{$search}%"));
                }))
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString()),
            'traders' => Trader::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'companies' => Trader::query()->where('type', 'company')->orderBy('name')->get(['id', 'name', 'phone']),
            'filters' => ['search' => $search, 'deleted' => $showDeleted],
            'deletedCount' => Vehicle::onlyTrashed()->count(),
            'messageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
            'vehicleLocations' => Schema::hasTable('vehicle_locations')
                ? VehicleLocation::query()->where('enabled', true)->orderBy('sort_order')->orderBy('id')->get()
                : [],
        ]);
    }
}
