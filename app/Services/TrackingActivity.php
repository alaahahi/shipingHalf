<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class TrackingActivity
{
    public const EVENTS = [
        'locations' => 'عرض سجل مواقع السيارة',
        'search' => 'بحث', 'clear' => 'مسح البحث', 'map' => 'فتح موقع على الخريطة',
        'zoom' => 'تغيير تكبير الخريطة', 'drag' => 'تحريك الخريطة',
        'vehicle' => 'ضغط على بطاقة سيارة', 'image' => 'عرض صورة', 'file' => 'فتح مرفق',
        'video' => 'فتح مشغل الفيديو', 'playing' => 'تشغيل الفيديو', 'pause' => 'إيقاف مؤقت',
        'seek' => 'تغيير موضع التشغيل', 'ended' => 'انتهى الفيديو', 'progress' => 'مشاهدة الفيديو',
        'close' => 'إغلاق المرفق', 'error' => 'تعذّر عرض المرفق', 'change' => 'تغيير الرقم',
        'cancel' => 'إلغاء تغيير الرقم', 'forget' => 'نسيان الرقم', 'scroll' => 'تصفح السيارات',
        'back' => 'عودة إلى الصفحة', 'history' => 'تنقل في سجل التصفح',
    ];

    public function start(Request $request, string $phone, string $name, bool $admin, int $count): string
    {
        $context = [
            'phone' => $phone, 'name' => Str::limit($name, 150), 'admin' => $admin,
            'session' => hash('sha256', $request->session()->getId()), 'expires' => time() + 86400,
        ];
        $query = $admin ? trim((string) $request->input('query')) : '';
        $action = $query !== '' ? 'بحث الإدارة' : ($request->boolean('clear') ? 'مسح البحث' : 'فتح ملف التتبع');
        $details = ['query' => $query, 'results' => $count];
        if ($admin && ($request->filled('status') || $request->filled('location'))) {
            $action = 'بحث وتصفية الإدارة';
            $details['status'] = $request->input('status');
            $details['location'] = \App\Models\VehicleLocation::find($request->integer('location'))?->name_ar;
        }
        $this->write($context, $action, $details);

        return Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR));
    }

    public function context(Request $request): array
    {
        try {
            $context = json_decode(Crypt::decryptString($request->input('token')), true);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            abort(403);
        }
        abort_unless(($context['expires'] ?? 0) > time()
            && ($context['session'] ?? null) === hash('sha256', $request->session()->getId())
            && preg_match('/^[1-9]\d{6,14}$/D', $context['phone'] ?? ''), 403);

        return $context;
    }

    public function path(string $number): string
    {
        return storage_path('app/private/tracking-logs/'.$number.'.txt');
    }

    public function write(array $context, string $action, array $details): void
    {
        $path = $this->path($context['phone']);
        $entry = [
            'time' => now('Asia/Baghdad')->toIso8601String(), 'phone' => $context['phone'],
            'name' => $context['name'], 'admin' => $context['admin'], 'action' => $action,
            'details' => $details,
        ];
        try {
            File::ensureDirectoryExists(dirname($path), 0700);
            File::append($path, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL, true);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function recent(): array
    {
        $recent = [];
        $cutoff = time() - 300;
        foreach (glob($this->path('*')) ?: [] as $path) {
            if (filemtime($path) < $cutoff) continue;
            $file = fopen($path, 'rb');
            if (!$file) continue;
            try {
                flock($file, LOCK_SH);
                fseek($file, max(0, fstat($file)['size'] - 8192));
                $lines = explode("\n", trim(stream_get_contents($file)));
                $last = json_decode(end($lines), true);
                if ($last && strtotime($last['time']) >= $cutoff) {
                    unset($last['details']);
                    $recent[] = $last;
                }
            } finally {
                fclose($file);
            }
        }
        return collect($recent)->sortByDesc('time')->values()->all();
    }
}
