<?php

namespace App\Http\Controllers;

use App\Models\ContainerStatus;
use Illuminate\Http\Request;

class ContainerStatusController extends Controller
{
    public function store(Request $request)
    {
        ContainerStatus::create($this->validated($request));

        return back()->with('success', 'تمت إضافة حالة الحاوية.');
    }

    public function update(Request $request, ContainerStatus $containerStatus)
    {
        $containerStatus->update($this->validated($request));

        return back()->with('success', 'تم تحديث حالة الحاوية.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'name_ckb' => ['required', 'string', 'max:100'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'enabled' => ['nullable', 'boolean'],
        ]);
        $data['enabled'] = $request->boolean('enabled');

        return $data;
    }
}
