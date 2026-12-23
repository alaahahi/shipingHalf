<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ImageKitService
{
    /**
     * ImageKit re-encodes a video on delivery, which spends the plan's limited video units.
     * Ask for the stored file as it is instead.
     */
    public static function deliveryUrl(?string $url, ?string $mime): ?string
    {
        if (! $url || ! str_starts_with((string) $mime, 'video/') || ! str_starts_with($url, 'https://ik.imagekit.io/')) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'tr=orig-true';
    }
    public function settings(): array
    {
        $values = Schema::hasTable('app_settings')
            ? AppSetting::query()->whereIn('key', ['imagekit_public_key', 'imagekit_private_key', 'imagekit_url_endpoint'])->pluck('value', 'key')
            : collect();
        $encrypted = $values->get('imagekit_private_key');

        return [
            'public_key' => $values->get('imagekit_public_key'),
            'private_key' => $encrypted ? Crypt::decryptString($encrypted) : null,
            'url_endpoint' => $values->get('imagekit_url_endpoint'),
        ];
    }

    public function publicSettings(): array
    {
        $settings = $this->settings();

        return [
            'public_key' => $settings['public_key'],
            'url_endpoint' => $settings['url_endpoint'],
            'configured' => filled($settings['public_key']) && filled($settings['private_key']) && filled($settings['url_endpoint']),
            'has_private_key' => filled($settings['private_key']),
        ];
    }

    public function save(array $data): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'imagekit_public_key'], ['value' => trim($data['public_key'])]);
        AppSetting::query()->updateOrCreate(['key' => 'imagekit_url_endpoint'], ['value' => rtrim(trim($data['url_endpoint']), '/')]);
        if (filled($data['private_key'] ?? null)) {
            AppSetting::query()->updateOrCreate(['key' => 'imagekit_private_key'], ['value' => Crypt::encryptString(trim($data['private_key']))]);
        }
    }

    public function uploadAuth(): array
    {
        $settings = $this->settings();
        abort_unless(filled($settings['public_key']) && filled($settings['private_key']) && filled($settings['url_endpoint']), 422, 'أكمل إعدادات ImageKit أولاً من صفحة الإعدادات.');

        $token = (string) Str::uuid();
        $expire = now()->addMinutes(10)->timestamp;

        return [
            'token' => $token,
            'expire' => $expire,
            'signature' => hash_hmac('sha1', $token.$expire, $settings['private_key']),
            'publicKey' => $settings['public_key'],
            'urlEndpoint' => $settings['url_endpoint'],
        ];
    }
}
