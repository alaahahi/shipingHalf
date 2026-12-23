<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Services\ImageKitService;
use Illuminate\Http\Request;

class ReleaseApprovalsController extends Controller
{
    public function index(Request $request)
    {
        $vehicles = Vehicle::with(['trader', 'consigneeTrader', 'attachments', 'container:id,container_no'])
            ->whereNotNull('delivery_approved_at')
            ->whereNull('deleted_at')
            ->orderByDesc('delivery_approved_at')
            ->get()
            ->map(function ($v) {
                $attachments = $v->attachments->map(function ($a) {
                    return [
                        'id'            => $a->id,
                        'original_name' => $a->original_name,
                        'url'           => $a->external
                            ? ImageKitService::deliveryUrl($a->external_url, $a->mime_type)
                            : url('storage/' . $a->path),
                        'mime_type'     => $a->mime_type,
                    ];
                });

                return [
                    'vin'                    => $v->vin,
                    'container_no'           => $v->container?->container_no,
                    'make'                   => $v->make,
                    'model'                  => $v->model,
                    'year'                   => $v->year,
                    'color'                  => $v->color,
                    'consignee_name'         => $v->consigneeTrader?->name ?? $v->consignee_name,
                    'delivery_approved_at'   => $v->delivery_approved_at?->format('Y-m-d'),
                    'delivery_approval_note' => $v->delivery_approval_note,
                    'attachments'            => $attachments,
                ];
            });

        return response()->json([
            'total'    => $vehicles->count(),
            'vehicles' => $vehicles,
        ]);
    }
}
