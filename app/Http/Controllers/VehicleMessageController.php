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
        $data = $request->validate(['template_type' => ['required', 'in:registration,erbil_arrival,location'], 'crossing' => ['nullable','string','max:100'], 'recipient' => ['nullable','in:trader,company'], 'location_id' => ['required_if:template_type,location','integer'], 'recipient_phone' => ['required_if:template_type,location','string'], 'locale' => ['required', 'in:ar,en,ckb,all']]);
        $status = $data['template_type'] === 'location';
        $recipient = $status && ($data['recipient'] ?? '') === 'company' ? $vehicle->consigneeTrader : $vehicle->trader;
        if (!$recipient?->phones() || ($status && ($recipient->phone !== $data['recipient_phone'] || (int)$data['location_id'] !== (int)$vehicle->vehicle_location_id))) {
            return back()->withErrors(['message' => 'رقم المستلم مفقود أو تغيّر الرقم أو الموقع. راجع بيانات السيارة.']);
        }
        $message = $status
            ? "السيارة {$vehicle->make} {$vehicle->model}\nVIN: {$vehicle->vin}\nالحالة الحالية: {$vehicle->location->name_ar}"
            : $templates->render($vehicle, $data['locale'], $data['template_type']);
        if (filled($data['crossing'] ?? null)) $message .= "\nالمعبر الحدودي: ".$data['crossing'];
        $failed = null;
        foreach ($recipient->phones() as $index => $phone) {
            $result = $waQueue->enqueueMessage($phone, $message, $data['template_type'], $recipient->name, 'vehicle-'.$vehicle->id.'-'.$data['template_type'].'-'.$recipient->id.'-'.now()->timestamp.($index ? '-'.$index : ''));
            $vehicle->messageLogs()->create([
                'trader_id' => $recipient->id, 'template_type' => $data['template_type'], 'locale' => $data['locale'],
                'phone' => $waQueue->formatPhone($phone), 'message' => $message, 'status' => $result['ok'] ? 'sent' : 'failed',
                'provider_reference' => data_get($result, 'data.id'), 'sent_at' => now(),
            ]);
            if (! $result['ok']) $failed = $result['message'];
        }
        if ($failed) return back()->withErrors(['message' => $failed]);

        return back()->with('success', $result['message']);
    }
}
