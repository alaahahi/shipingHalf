<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\Request;

class VehiclesController extends Controller
{
    public function index(Request $request)
    {
        $vehicles = Vehicle::with(['trader', 'consigneeTrader', 'location', 'container:id,container_no'])
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($v) => [
                'id'               => $v->id,
                'stock_no'         => $v->stock_no,
                'vin'              => $v->vin,
                'container_no'     => $v->container?->container_no,
                'make'             => $v->make,
                'model'            => $v->model,
                'year'             => $v->year,
                'color'            => $v->color,
                'status'           => $v->status,
                'location'         => $v->location?->name_ar,
                'trader_name'      => $v->trader?->name,
                'trader_phone'     => $v->trader?->phone,
                'consignee_name'   => $v->consigneeTrader?->name ?? $v->consignee_name,
                'consignee_phone'  => $v->consigneeTrader?->phone,
                'purchased_at'          => $v->purchased_at?->format('Y-m-d'),
                'delivery_approved_at'  => $v->delivery_approved_at?->format('Y-m-d'),
                'delivery_approval_note'=> $v->delivery_approval_note,
                'created_at'            => $v->created_at->format('Y-m-d H:i'),
            ]);

        return response()->json([
            'total'    => $vehicles->count(),
            'vehicles' => $vehicles,
        ]);
    }
}

