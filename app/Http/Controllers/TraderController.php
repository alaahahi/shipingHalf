<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\TraderAlias;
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
            'traders' => Trader::with('aliases:id,trader_id,name')->withCount(['vehicles', 'consigneeVehicles'])
                ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('phone2', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('aliases', fn ($q) => $q->where('normalized_name', 'like', '%'.TraderAlias::keyFor($search).'%'));
                }))
                ->orderByDesc('id')->paginate(25)->withQueryString(),
            'mergeTargets' => Trader::query()->orderBy('name')->get(['id', 'name', 'type', 'phone']),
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
            $trader->aliases()->update(['trader_id' => $target->id]);
            if ($trader->name !== 'غير محدد') {
                TraderAlias::remember($target, $trader->name);
            }
            DB::table('vehicles')->where('trader_id', $trader->id)->update(['trader_id' => $target->id]);
            DB::table('vehicles')->where('consignee_trader_id', $trader->id)->update(['consignee_trader_id' => $target->id, 'consignee_name' => $target->name]);
            DB::table('vehicle_message_logs')->where('trader_id', $trader->id)->update(['trader_id' => $target->id]);

            $target->update([
                'phone' => $target->phone ?: $trader->phone,
                'phone2' => $target->phone2 ?: collect($trader->phones())->first(fn ($phone) => $phone !== ($target->phone ?: $trader->phone)),
                'email' => $target->email ?: $trader->email,
                'opening_balance' => round((float) $target->opening_balance + (float) $trader->opening_balance, 2),
            ]);
            $trader->forceDelete();
        });

        return back()->with('success', 'تم دمج التاجر ونقل السيارات وسجل الرسائل والرصيد إلى السجل المختار، ثم حذف السجل المكرر.');
    }

    public function destroy(Trader $trader)
    {
        if ($trader->name === 'غير محدد' || $trader->aliases()->exists() || (float) $trader->opening_balance !== 0.0 ||
            $trader->vehicles()->withTrashed()->exists() || $trader->consigneeVehicles()->withTrashed()->exists() ||
            DB::table('vehicle_message_logs')->where('trader_id', $trader->id)->exists()) {
            return back()->withErrors(['delete' => 'السجل محمي أو مرتبط بسيارات أو رسائل أو رصيد. استخدم الدمج لنقل البيانات.']);
        }
        $trader->delete();

        return back()->with('success', 'تم حذف السجل');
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
        $alias = $request->validate(['alias' => ['nullable', 'string', 'max:255']])['alias'] ?? null;
        if (filled($alias) && Trader::where('type', $data['type'])->whereKeyNot($trader->id)->where('name', $alias)->exists()) {
            return back()->withErrors(['alias' => 'هذا الاسم موجود حالياً. استخدم الدمج لنقل بياناته.']);
        }
        DB::transaction(function () use ($trader, $data, $alias) {
            if ($trader->type !== $data['type']) {
                $keys = $trader->aliases()->pluck('normalized_name');
                if (TraderAlias::where('type', $data['type'])->whereIn('normalized_name', $keys)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['type' => 'أحد الأسماء القديمة مرتبط بسجل من النوع الجديد.']);
                }
                $trader->aliases()->update(['type' => $data['type']]);
            }
            $trader->update($data);
            if (filled($alias)) TraderAlias::remember($trader, $alias);
        });

        return back()->with('success', 'تم تحديث بيانات التاجر بنجاح');
    }

    /** Saves only the phone, so it can be entered from anywhere (e.g. before sending a WhatsApp message). */
    public function updatePhone(Request $request, Trader $trader)
    {
        $digits = strtr((string) $request->input('phone'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $request->merge(['phone' => preg_replace('/[^0-9+]/', '', $digits)]);
        $data = $request->validate(
            ['phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9]{7,20}$/']],
            ['phone.regex' => 'أدخل رقم الهاتف بالأرقام فقط، ويمكن أن يبدأ بعلامة +.', 'phone.required' => 'أدخل رقم الهاتف.'],
        );
        $trader->update(['phone' => $data['phone']]);

        return response()->json(['phone' => $trader->phone]);
    }

    private function validated(Request $request): array
    {
        foreach (['phone', 'phone2'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => preg_replace('/[^0-9+]/', '', (string) $request->input($field))]);
            }
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['trader', 'company'])],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]{7,20}$/'],
            'phone2' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'opening_balance' => ['nullable', 'numeric'],
        ], [
            'phone.regex' => 'أدخل رقم الهاتف بالأرقام فقط، ويمكن أن يبدأ بعلامة +.',
            'phone2.regex' => 'أدخل الرقم الثاني بالأرقام فقط، ويمكن أن يبدأ بعلامة +.',
        ]);
    }
}
