<?php

namespace App\Http\Controllers;

use App\Services\VehicleMessageTemplateService;
use App\Services\WaQueueService;
use App\Services\ImageKitService;
use App\Models\VehicleLocation;
use App\Models\ContainerStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function index(Request $request, VehicleMessageTemplateService $messageTemplates, WaQueueService $waQueue, ImageKitService $imageKit)
    {
        Artisan::call('migrate:status', ['--no-ansi' => true]);

        return Inertia::render('Settings/Index', [
            'migrationStatus' => Artisan::output(),
            'errorLog' => $this->tail(storage_path('logs/laravel.log'), 250),
            'logoUrl' => $this->logoUrl(),
            'vehicleMessageTemplates' => [
                'registration' => $messageTemplates->templates('registration'),
                'erbil_arrival' => $messageTemplates->templates('erbil_arrival'),
            ],
            'waQueueSettings' => $waQueue->settings(),
            'imageKitSettings' => $imageKit->publicSettings(),
            'vehicleLocations' => Schema::hasTable('vehicle_locations')
                ? VehicleLocation::query()->orderBy('sort_order')->orderBy('id')->get()
                : [],
            'containerStatuses' => Schema::hasTable('container_statuses')
                ? ContainerStatus::query()->orderBy('sort_order')->orderBy('id')->get()
                : [],
        ]);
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
}
