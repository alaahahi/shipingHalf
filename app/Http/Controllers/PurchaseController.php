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
        $extraFilters = $request->validate(['location' => ['nullable', 'integer', 'exists:vehicle_locations,id'], 'source' => ['nullable', 'string', 'max:150'], 'approval' => ['nullable', 'in:approved,pending'], 'consignee' => ['nullable', 'integer', 'exists:traders,id']]);

        return Inertia::render('Purchases/Index', [
            'purchases' => Inertia::scroll(fn () => Vehicle::query()
                ->when($showDeleted, fn ($query) => $query->onlyTrashed())
                ->with([
                    'trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading', 'transportReceipts', 'attachments' => fn ($files) => $files->latest(), 'messageLogs' => fn ($logs) => $logs->latest('sent_at')->latest('id'),
                    'locationHistory' => fn ($history) => $history->with(['fromLocation', 'toLocation'])->latest('changed_at')->latest('id')->limit(20),
                ])
                ->where('status', 'purchased')
                ->when($extraFilters['location'] ?? null, fn ($query, $location) => $query->where('vehicle_location_id', $location))
                ->when($extraFilters['source'] ?? null, fn ($query, $source) => $query->where('source', $source))
                ->when(($extraFilters['approval'] ?? null) === 'approved', fn ($query) => $query->whereNotNull('delivery_approved_at'))
                ->when(($extraFilters['approval'] ?? null) === 'pending', fn ($query) => $query->whereNull('delivery_approved_at'))
                ->when($extraFilters['consignee'] ?? null, fn ($query, $consignee) => $query->where('consignee_trader_id', $consignee))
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
            'filters' => ['search' => $search, 'deleted' => $showDeleted] + $extraFilters,
            'deletedCount' => Vehicle::onlyTrashed()->count(),
            'messageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
            'vehicleLocations' => Schema::hasTable('vehicle_locations')
                ? VehicleLocation::query()->where('enabled', true)->orderBy('sort_order')->orderBy('id')->get()
                : [],
            'sources' => Vehicle::whereNotNull('source')->distinct()->orderBy('source')->pluck('source'),
        ]);
    }
}
