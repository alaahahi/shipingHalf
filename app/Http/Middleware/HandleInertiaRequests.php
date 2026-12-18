<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use App\Models\AppSetting;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'auth' => fn () => [
            'user' => $request->user() ? ['id' => $request->user()->id, 'name' => $request->user()->name, 'email' => $request->user()->email] : null,
        ], 'branding' => [
            'app_name' => fn () => AppSetting::query()->where('key', 'app_name')->value('value') ?: 'هاف أوتو',
            'logo_url' => function () {
                $logo = collect(Storage::disk('local')->files('branding'))->first(fn ($path) => str_starts_with(basename($path), 'logo.'));

                return $logo ? route('branding.logo').'?v='.filemtime(Storage::disk('local')->path($logo)) : null;
            },
        ], 'locationChanges' => function () use ($request) {
            $ids = $request->session()->get('location_changes', []);
            return $ids ? \App\Models\Vehicle::with(['trader:id,name,phone', 'consigneeTrader:id,name,phone', 'location:id,name_ar'])
                ->whereIn('id', $ids)->get(['id','vin','make','model','vehicle_location_id','trader_id','consignee_trader_id','crossing_point']) : [];
        }, 'flash' => [
            'success' => fn () => $request->session()->get('success'),
            'import_preview' => fn () => $request->session()->get('import_preview'),
            'google_sheet_sync_report' => fn () => $request->session()->get('google_sheet_sync_report'),
        ]];
    }
}
