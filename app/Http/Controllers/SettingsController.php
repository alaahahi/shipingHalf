<?php

namespace App\Http\Controllers;

use App\Services\VehicleMessageTemplateService;
use App\Services\WaQueueService;
use App\Services\ImageKitService;
use App\Services\GoogleSheetsService;
use App\Models\Garage;
use App\Models\VehicleLocation;
use App\Services\TrackingAdmins;
use App\Models\ContainerStatus;
use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Illuminate\Validation\ValidationException;
use Throwable;

class SettingsController extends Controller
{
    public function index(Request $request, VehicleMessageTemplateService $messageTemplates, WaQueueService $waQueue, ImageKitService $imageKit, GoogleSheetsService $googleSheets)
    {
        Artisan::call('migrate:status', ['--no-ansi' => true]);
        $googleSheetsSettings = $googleSheets->publicSettings();
        $pendingSyncReport = $googleSheetsSettings['last_sync_report'] ?? null;
        if ($pendingSyncReport && $request->session()->get('google_sheet_seen_report_id') === ($pendingSyncReport['id'] ?? null)) {
            $pendingSyncReport = null;
        } elseif ($pendingSyncReport) {
            $request->session()->put('google_sheet_seen_report_id', $pendingSyncReport['id'] ?? null);
        }
        $googleSheetsSettings['pending_sync_report'] = $pendingSyncReport;

        return Inertia::render('Settings/Index', [
            'migrationStatus' => Artisan::output(),
            'errorLog' => $this->tail(storage_path('logs/laravel.log'), 250),
            'logoUrl' => $this->logoUrl(),
            'appName' => AppSetting::query()->where('key', 'app_name')->value('value') ?: 'هاف أوتو',
            'vehicleMessageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
            'waQueueSettings' => $waQueue->settings(),
            'imageKitSettings' => $imageKit->publicSettings(),
            'googleSheetsSettings' => $googleSheetsSettings,
            'vehicleLocations' => Schema::hasTable('vehicle_locations')
                ? VehicleLocation::query()->orderBy('sort_order')->orderBy('id')->get()
                : [],
            'containerStatuses' => Schema::hasTable('container_statuses')
                ? ContainerStatus::query()->orderBy('sort_order')->orderBy('id')->get()
                : [],
            'apiToken' => AppSetting::where('key', 'api_token')->value('value'),
            'trackingAdmins' => app(TrackingAdmins::class)->all(),
            'garages' => Garage::choices(),
        ]);
    }

    public function updateTrackingAdmins(Request $request, TrackingAdmins $admins)
    {
        $phones = array_map(function ($phone) {
            $digits = strtr((string) $phone, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

            return preg_replace('/[^0-9+]/', '', $digits);
        }, (array) $request->input('phones', []));
        $request->merge(['phones' => array_values(array_filter($phones, fn ($phone) => $phone !== ''))]);
        $data = $request->validate(
            ['phones' => ['present', 'array', 'max:20'], 'phones.*' => ['string', 'regex:/^\+?[0-9]{10,20}$/']],
            ['phones.*.regex' => 'رقم الإدارة يجب أن يكون 10 أرقام على الأقل.'],
        );
        $admins->save($data['phones']);

        return back()->with('success', 'تم حفظ أرقام الإدارة لصفحة التتبع.');
    }

    public function updateAppName(Request $request)
    {
        $data = $request->validate(['app_name' => ['required', 'string', 'max:80']]);
        AppSetting::query()->updateOrCreate(['key' => 'app_name'], ['value' => trim($data['app_name'])]);

        return back()->with('success', 'تم تحديث اسم المشروع.');
    }

    public function updateGoogleSheets(Request $request, GoogleSheetsService $googleSheets)
    {
        $credentialJson = $request->input('service_account_json');
        // Never flash the private service-account JSON back into the session on validation errors.
        $request->merge(['service_account_json' => null]);
        $data = $request->validate([
            'url' => ['required', 'url', 'starts_with:https://docs.google.com/spreadsheets/d/', 'max:500'],
            'containers_url' => ['nullable', 'url', 'starts_with:https://docs.google.com/spreadsheets/d/', 'max:500'],
            'tab' => ['required', 'string', 'max:100'],
            'interval_days' => ['required', 'integer', 'between:1,30'],
            'enabled' => ['nullable', 'boolean'],
        ]);
        $hasSavedCredentials = $googleSheets->publicSettings()['has_service_account'];
        if (filled($credentialJson)) {
            if (! is_string($credentialJson) || strlen($credentialJson) > 30000) {
                throw ValidationException::withMessages(['service_account_json' => 'ملف JSON كبير جداً أو بصيغة غير نصية.']);
            }
            $credentials = json_decode($credentialJson, true);
            if (! is_array($credentials) || ! filled($credentials['client_email'] ?? null) || ! filled($credentials['private_key'] ?? null)) {
                throw ValidationException::withMessages(['service_account_json' => 'ملف JSON غير صالح أو ينقصه client_email/private_key.']);
            }
            $data['service_account_json'] = $credentialJson;
        } elseif (! $hasSavedCredentials) {
            throw ValidationException::withMessages(['service_account_json' => 'ألصق ملف JSON لحساب الخدمة أول مرة.']);
        }
        $data['enabled'] = $request->boolean('enabled');
        $googleSheets->save($data);

        return back()->with('success', 'تم حفظ إعدادات Google Sheets والمزامنة.');
    }

    public function syncGoogleSheets(GoogleSheetsService $googleSheets)
    {
        try {
            $exitCode = Artisan::call('google-sheets:sync-vehicles', ['--force' => true]);
            $output = trim(Artisan::output());
            if ($exitCode !== 0) {
                return back()->withErrors(['google_sheets' => $output ?: 'فشلت مزامنة Google Sheets. راجع سجل الأخطاء لمعرفة السبب.']);
            }

            return back()->with('success', $output ?: 'اكتملت مزامنة Google Sheets.')
                ->with('google_sheet_sync_report', $googleSheets->publicSettings()['last_sync_report'] ?? null);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['google_sheets' => 'تعذر تشغيل مزامنة Google Sheets. راجع سجل الأخطاء لمعرفة السبب.']);
        }
    }

    public function updateImageKit(Request $request, ImageKitService $imageKit)
    {
        $data = $request->validate([
            'public_key' => ['required', 'string', 'max:150'],
            'private_key' => ['nullable', 'string', 'max:250'],
            'url_endpoint' => ['required', 'url', 'starts_with:https://ik.imagekit.io/', 'max:500'],
        ]);
        abort_unless(filled($data['private_key'] ?? null) || $imageKit->publicSettings()['has_private_key'], 422, 'أدخل المفتاح الخاص لإكمال إعداد ImageKit.');
        $imageKit->save($data);

        return back()->with('success', 'تم حفظ إعدادات ImageKit بشكل مشفر.');
    }

    public function updateWaQueue(Request $request, WaQueueService $waQueue)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'], 'base_url' => ['required', 'url', 'max:500'], 'sender_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $waQueue->save($data);

        return back()->with('success', 'تم حفظ إعدادات WA Queue.');
    }

    public function testWaQueue(WaQueueService $waQueue)
    {
        $result = $waQueue->probeConnection();
        if (! $result['ok']) return back()->withErrors(['wa_queue' => $result['message']]);

        return back()->with('success', $result['message']);
    }

    public function updateVehicleMessageTemplates(Request $request, VehicleMessageTemplateService $messageTemplates)
    {
        $data = $request->validate([
            'ar' => ['required', 'string', 'max:10000'],
            'en' => ['required', 'string', 'max:10000'],
            'ckb' => ['required', 'string', 'max:10000'],
        ]);

        $messageTemplates->save('registration', $data);

        return back()->with('success', 'تم تحديث رسائل السيارات بثلاث لغات.');
    }

    public function updateErbilArrivalTemplates(Request $request, VehicleMessageTemplateService $messageTemplates)
    {
        $data = $request->validate([
            'ar' => ['required', 'string', 'max:10000'],
            'en' => ['required', 'string', 'max:10000'],
            'ckb' => ['required', 'string', 'max:10000'],
        ]);

        $messageTemplates->save('erbil_arrival', $data);

        return back()->with('success', 'تم تحديث رسائل وصول السيارة إلى أربيل.');
    }

    public function uploadLogo(Request $request)
    {
        $file = $request->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072']])['logo'];
        foreach (Storage::disk('local')->files('branding') as $oldFile) {
            Storage::disk('local')->delete($oldFile);
        }
        $file->storeAs('branding', 'logo.'.$file->extension());

        return back()->with('success', 'تم تحديث شعار النظام.');
    }

    public function runMigrations(Request $request)
    {
        $backupExit = Artisan::call('system:backup');
        abort_if($backupExit !== 0, 500, 'فشل إنشاء النسخة الاحتياطية. لم يتم تشغيل migrations.');
        $migrationExit = Artisan::call('migrate', ['--force' => true]);
        abort_if($migrationExit !== 0, 500, 'فشل تشغيل migrations.');

        return back()->with('success', 'تم إنشاء Backup وتشغيل migrations بنجاح.');
    }

    public function clearErrorLog()
    {
        $path = storage_path('logs/laravel.log');
        if (File::exists($path)) {
            abort_if(File::put($path, '') === false, 500, 'تعذر تفريغ سجل الأخطاء.');
        }

        return back()->with('success', 'تم تفريغ سجل أخطاء Laravel.');
    }

    public function logo()
    {
        $path = $this->logoPath();
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=3600']);
    }

    private function logoPath(): ?string
    {
        return collect(Storage::disk('local')->files('branding'))->first(fn ($path) => str_starts_with(basename($path), 'logo.'));
    }

    private function logoUrl(): ?string
    {
        return $this->logoPath() ? route('branding.logo').'?v='.File::lastModified(Storage::disk('local')->path($this->logoPath())) : null;
    }

    private function tail(string $path, int $lines): string
    {
        if (! File::exists($path)) {
            return 'لا يوجد سجل أخطاء حتى الآن.';
        }
        $content = trim(File::get($path));
        if ($content === '') return 'لا يوجد سجل أخطاء حتى الآن.';
        $rows = preg_split('/\R/', $content) ?: [];

        return implode(PHP_EOL, array_slice($rows, -$lines));
    }

    public function regenerateApiToken()
    {
        $token = bin2hex(random_bytes(32));
        AppSetting::updateOrCreate(['key' => 'api_token'], ['value' => $token]);
        return back()->with('success', 'تم إنشاء توكن API جديد.');
    }
}


