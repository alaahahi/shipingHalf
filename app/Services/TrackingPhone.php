<?php

namespace App\Services;

final class TrackingPhone
{
    public static function normalize(?string $phone): ?string
    {
        $value = strtr(trim((string) $phone), array_combine(
            mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789')
        ));
        $value = preg_replace('/[\s().\-\x{200E}\x{200F}]/u', '', $value);
        if (!preg_match('/^\+?[0-9]+$/D', $value)) return null;

        $international = str_starts_with($value, '+') || str_starts_with($value, '00');
        $digits = preg_replace('/^(?:\+|00)/', '', $value);
        if (!$international && preg_match('/^0?7\d{9}$/D', $digits)) {
            $digits = '964'.ltrim($digits, '0');
        }
        if (preg_match('/^96407\d{9}$/D', $digits)) $digits = '964'.substr($digits, 4);

        return preg_match('/^[1-9]\d{6,14}$/D', $digits) ? $digits : null;
    }
}
