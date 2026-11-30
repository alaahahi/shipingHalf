<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use App\Services\VehicleMessageTemplateService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseController extends Controller
{
    public function index(Request $request, VehicleMessageTemplateService $messageTemplates)
    {
        $search = trim((string) $request->search);

        return Inertia::render('Purchases/Index', [
            'purchases' => Inertia::scroll(fn () => Vehicle::query()
                ->with(['trader', 'messageLogs' => fn ($logs) => $logs->latest('sent_at')->latest('id')])
                ->where('status', 'purchased')
                ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('vin', 'like', "%{$search}%")
                        ->orWhere('stock_no', 'like', "%{$search}%")
                        ->orWhere('lot_no', 'like', "%{$search}%")
                        ->orWhere('make', 'like', "%{$search}%")
                        ->orWhereHas('trader', fn ($trader) => $trader->where('name', 'like', "%{$search}%"));
                }))
                ->orderByDesc('purchased_at')
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString()),
            'traders' => Trader::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'filters' => ['search' => $search],
            'messageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
        ]);
    }
}
