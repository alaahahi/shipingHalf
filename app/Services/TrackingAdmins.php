<?php

namespace App\Services;

use App\Models\AppSetting;

/** Phones that may look up any car on the public tracking page. */
class TrackingAdmins
{
    private const KEY = 'tracking_admin_phones';

    /** @return list<string> */
    public function all(): array
    {
        $stored = json_decode((string) AppSetting::query()->where('key', self::KEY)->value('value'), true);

        return is_array($stored) ? array_values($stored) : [];
    }

    /** @param list<string> $phones */
    public function save(array $phones): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => json_encode(array_values(array_unique($phones)))]);
    }

    public function matches(string $lastTenDigits): bool
    {
        foreach ($this->all() as $phone) {
            if (substr(preg_replace('/\D+/', '', $phone) ?? '', -10) === $lastTenDigits) return true;
        }

        return false;
    }
}
