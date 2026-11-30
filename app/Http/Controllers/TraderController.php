<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TraderController extends Controller
{
    public function index()
    {
        return Inertia::render('Traders/Index', ['traders' => Trader::withCount(['vehicles', 'consigneeVehicles'])->latest()->paginate(15)]);
    }

    public function store(Request $request)
    {
        Trader::create($this->validated($request));

        return back()->with('success', 'تمت إضافة التاجر بنجاح');
    }

    public function update(Request $request, Trader $trader)
    {
        $data = $this->validated($request);
        if ($data['type'] === 'trader' && $trader->consigneeVehicles()->exists()) {
            return back()->withErrors(['type' => 'لا يمكن تغيير النوع إلى تاجر ما دامت الشركة مرتبطة بسيارات كمستلم.']);
        }
        $trader->update($data);

        return back()->with('success', 'تم تحديث بيانات التاجر بنجاح');
    }

    private function validated(Request $request): array
    {
        if ($request->has('phone')) {
            $request->merge([
                'phone' => preg_replace('/[^0-9+]/', '', (string) $request->input('phone')),
            ]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['trader', 'company'])],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'opening_balance' => ['nullable', 'numeric'],
        ], [
            'phone.regex' => 'أدخل رقم الهاتف بالأرقام فقط، ويمكن أن يبدأ بعلامة +.',
        ]);
    }
}
