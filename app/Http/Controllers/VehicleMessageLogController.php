<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleMessageLog;
use Illuminate\Http\Request;

class VehicleMessageLogController extends Controller
{
    public function store(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'template_type' => ['required', 'in:registration,erbil_arrival'],
            'locale' => ['required', 'in:ar,en,ckb,all'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:20000'],
            'status' => ['required', 'in:sent,failed'],
            'provider_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $log = $vehicle->messageLogs()->create([
            ...$data,
            'trader_id' => $vehicle->trader_id,
            'sent_at' => now(),
        ]);

        return response()->json(['data' => $log], 201);
    }

    public function updateReply(Request $request, VehicleMessageLog $vehicleMessageLog)
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:10000']]);
        $vehicleMessageLog->update(['reply' => trim($data['reply']), 'replied_at' => now()]);

        return back()->with('success', 'تم حفظ جواب التاجر.');
    }
}
