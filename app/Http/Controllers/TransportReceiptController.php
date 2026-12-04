<?php

namespace App\Http\Controllers;

use App\Models\TransportReceipt;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransportReceiptController extends Controller
{
    public function store(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'payer_name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_at' => ['required', 'date'],
        ]);
        $receipt = $vehicle->transportReceipts()->create($data + ['currency' => 'USD']);

        return redirect()->route('transport-receipts.show', $receipt);
    }

    public function show(TransportReceipt $transportReceipt)
    {
        $transportReceipt->load(['vehicle.trader', 'vehicle.roadShipment']);

        return Inertia::render('TransportReceipts/Show', ['receipt' => $transportReceipt]);
    }
}
