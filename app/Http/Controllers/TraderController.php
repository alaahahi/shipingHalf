<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TraderController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->search);

        return Inertia::render('Traders/Index', [
            'traders' => Inertia::scroll(fn () => Trader::withCount(['vehicles', 'consigneeVehicles'])
                ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                }))
                ->latest()->paginate(15)->withQueryString()),
            'mergeTargets' => Trader::query()->orderBy('name')->get(['id', 'name', 'type']),
            'filters' => ['search' => $search],
        ]);
    }

    public function merge(Request $request, Trader $trader)
    {
        $data = $request->validate([
            'target_id' => ['required', 'integer', 'not_in:'.$trader->id, Rule::exists('traders', 'id')->where(fn ($query) => $query->where('type', $trader->type)->whereNull('deleted_at'))],
        ]);
        $target = Trader::query()->where('type', $trader->type)->findOrFail($data['target_id']);

        DB::transaction(function () use ($trader, $target) {
            DB::table('vehicles')->where('trader_id', $trader->id)->update(['trader_id' => $target->id]);
            DB::table('vehicles')->where('consignee_trader_id', $trader->id)->update(['consignee_trader_id' => $target->id]);
            DB::table('vehicle_message_logs')->where('trader_id', $trader->id)->update(['trader_id' => $target->id]);

            $target->update([
                'phone' => $target->phone ?: $trader->phone,
                'email' => $target->email ?: $trader->email,
                'opening_balance' => round((float) $target->opening_balance + (float) $trader->opening_balance, 2),
            ]);
            $trader->forceDelete();
        });

        return back()->with('success', 'تم دمج التاجر ونقل السيارات وسجل الرسائل والرصيد إلى السجل المختار، ثم حذف السجل المكرر.');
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
