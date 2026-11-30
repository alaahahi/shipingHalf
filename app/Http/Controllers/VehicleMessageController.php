<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\VehicleMessageTemplateService;
use App\Services\WaQueueService;
use Illuminate\Http\Request;

class VehicleMessageController extends Controller
{
    public function __invoke(Request $request, Vehicle $vehicle, VehicleMessageTemplateService $templates, WaQueueService $waQueue)
    {
        $data = $request->validate(['template_type' => ['required', 'in:registration,erbil_arrival'], 'locale' => ['required', 'in:ar,en,ckb,all']]);
        $vehicle->loadMissing('trader');
        abort_unless(filled($vehicle->trader?->phone), 422, 'لا يوجد رقم هاتف للتاجر.');
        $message = $templates->render($vehicle, $data['locale'], $data['template_type']);
        $result = $waQueue->enqueueMessage($vehicle->trader->phone, $message, $data['template_type'], $vehicle->trader->name, 'vehicle-'.$vehicle->id.'-'.$data['template_type'].'-'.now()->timestamp);
        $vehicle->messageLogs()->create([
            'trader_id' => $vehicle->trader_id, 'template_type' => $data['template_type'], 'locale' => $data['locale'],
            'phone' => $waQueue->formatPhone($vehicle->trader->phone), 'message' => $message, 'status' => $result['ok'] ? 'sent' : 'failed',
            'provider_reference' => data_get($result, 'data.id'), 'sent_at' => now(),
        ]);
        if (! $result['ok']) return back()->withErrors(['message' => $result['message']]);

        return back()->with('success', $result['message']);
    }
}
