<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TraderController extends Controller
{
    public function index()
    {
        return Inertia::render('Traders/Index', ['traders' => Trader::withCount('vehicles')->latest()->paginate(15)]);
    }

    public function store(Request $request)
    {
        Trader::create($this->validated($request));

        return back()->with('success', 'تمت إضافة التاجر بنجاح');
    }

    public function update(Request $request, Trader $trader)
    {
        $trader->update($this->validated($request));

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
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'opening_balance' => ['nullable', 'numeric'],
        ], [
            'phone.required' => 'رقم هاتف التاجر مطلوب.',
            'phone.regex' => 'أدخل رقم الهاتف بالأرقام فقط، ويمكن أن يبدأ بعلامة +.',
        ]);
    }
}
