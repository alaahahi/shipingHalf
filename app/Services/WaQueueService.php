<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class WaQueueService
{
    public function settings(): array
    {
        $defaults = ['enabled' => false, 'base_url' => null, 'sender_id' => null];
        if (! Schema::hasTable('app_settings')) {
            return $defaults;
        }
        $values = AppSetting::query()->whereIn('key', ['wa_queue_enabled', 'wa_queue_base_url', 'wa_queue_sender_id'])->pluck('value', 'key');

        return [
            'enabled' => filter_var($values->get('wa_queue_enabled', false), FILTER_VALIDATE_BOOL),
            'base_url' => $values->get('wa_queue_base_url'),
            'sender_id' => $values->get('wa_queue_sender_id'),
        ];
    }

    public function save(array $data): void
    {
        foreach (['enabled', 'base_url', 'sender_id'] as $field) {
            AppSetting::query()->updateOrCreate(['key' => 'wa_queue_'.$field], ['value' => $field === 'enabled' ? ($data[$field] ? '1' : '0') : ($data[$field] ?? null)]);
        }
    }

    public function probeConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'فعّل WA Queue وأدخل Base URL أولاً.'];
        }
        try {
            $response = $this->client()->get('/senders/monitor');
            $senders = $response->successful() ? ($response->json('senders') ?? []) : [];
            $online = collect($senders)->where('api_connected', true)->count();

            return ['ok' => $response->successful() && $online > 0, 'message' => $online > 0 ? "الاتصال يعمل — {$online} مرسل متصل." : 'تم الوصول إلى WA Queue لكن لا يوجد مرسل WhatsApp متصل.'];
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'تعذر الاتصال بخادم WA Queue.'];
        }
    }

    public function enqueueMessage(string $phone, string $message, string $event, string $recipientName, string $uniqueKey): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'WA Queue غير مفعّل أو غير مضبوط.'];
        }
        $phone = $this->formatPhone($phone);
        if (! $phone) {
            return ['ok' => false, 'message' => 'رقم هاتف التاجر غير صالح.'];
        }
        try {
            $response = $this->client()->post('/queue', [
                'phone' => $phone, 'message' => Str::limit(trim($message), 4096, ''), 'source' => 'haulf-logistics',
                'event' => $event, 'recipient_name' => $recipientName, 'unique_key' => $uniqueKey, 'created_by' => 'haulf-logistics', 'priority' => 5,
            ]);
            $data = $response->json('data') ?? $response->json();

            return ['ok' => $response->successful(), 'message' => $response->successful() ? 'تمت إضافة الرسالة إلى طابور واتساب.' : ((string) ($response->json('message') ?? "فشل الإرسال HTTP {$response->status()}")), 'data' => is_array($data) ? $data : []];
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'تعذر الاتصال بخادم WA Queue.'];
        }
    }

    public function formatPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone ?? '') ?? '';
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        if (str_starts_with($digits, '0')) $digits = '964'.substr($digits, 1);

        return $digits !== '' && strlen($digits) <= 19 ? '+'.$digits : null;
    }

    private function isConfigured(): bool
    {
        $settings = $this->settings();

        return $settings['enabled'] && filled($settings['base_url']);
    }

    private function client()
    {
        return Http::baseUrl(rtrim((string) $this->settings()['base_url'], '/'))->acceptJson()->asJson()->timeout(20);
    }
}
