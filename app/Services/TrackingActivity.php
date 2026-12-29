<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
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
        return Storage::disk('local')->path('tracking-logs/'.$number.'.txt');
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

    public function history(string $number, array $filters): array
    {
        $file = fopen($this->path($number), 'rb');
        $offset = ($filters['page'] - 1) * 30;
        $matches = 0;
        $rows = [];
        $query = mb_strtolower($filters['query'] ?? '');
        try {
            // Read from the latest event backwards, without loading the full log.
            $position = fstat($file)['size'];
            $partial = '';
            while ($position > 0) {
                $length = min(32768, $position);
                $position -= $length;
                fseek($file, $position);
                $lines = explode("\n", fread($file, $length).$partial);
                $partial = $position ? array_shift($lines) : '';
                foreach (array_reverse($lines) as $line) {
                    $event = json_decode($line, true);
                    if (!isset($event['time'], $event['action'])) continue;
                    if (!empty($filters['date']) && !str_starts_with($event['time'], $filters['date'])) continue;
                    $action = $event['action'];
                    $include = match ($filters['kind'] ?? '') {
                        'video' => isset($event['details']['position']) || str_contains($action, 'فيديو'),
                        'search' => str_contains($action, 'بحث'),
                        'image' => $action === self::EVENTS['image'],
                        'location' => str_contains($action, 'مواقع') || str_contains($action, 'الخريطة'),
                        default => true,
                    };
                    if (!$include || ($query !== '' && !str_contains(mb_strtolower($line), $query))) continue;
                    if ($matches++ < $offset) continue;
                    if (count($rows) === 30) return ['rows' => $rows, 'more' => true];
                    $rows[] = $event;
                }
            }
        } finally {
            fclose($file);
        }
        return ['rows' => $rows, 'more' => false];
    }

    public function resetLog(string $number, int $expectedBytes): void
    {
        $path = $this->path($number);
        abort_unless(is_file($path), 404);
        $file = fopen($path, 'r+b');
        try {
            abort_unless(flock($file, LOCK_EX), 503);
            abort_if(fstat($file)['size'] !== $expectedBytes, 409);
            abort_unless(ftruncate($file, 0), 500);
        } finally {
            fclose($file);
        }
    }

    public function recent(bool $all = false): array
    {
        $recent = [];
        $cutoff = time() - 300;
        foreach (glob($this->path('*')) ?: [] as $path) {
            if (!$all && filemtime($path) < $cutoff) continue;
            $file = fopen($path, 'rb');
            if (!$file) continue;
            try {
                flock($file, LOCK_SH);
                $bytes = fstat($file)['size'];
                if (!$bytes) continue;
                fseek($file, max(0, $bytes - 8192));
                $lines = explode("\n", trim(stream_get_contents($file)));
                $last = json_decode(end($lines), true);
                if ($last && ($all || strtotime($last['time']) >= $cutoff)) {
                    $last['bytes'] = $bytes;
                    $last['active'] = strtotime($last['time']) >= $cutoff;
                    $last['today'] = str_starts_with($last['time'], now('Asia/Baghdad')->toDateString());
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
