<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;
use RuntimeException;

class GoogleSheetsService
{
    public function settings(): array
    {
        $values = Schema::hasTable('app_settings')
            ? AppSetting::query()->whereIn('key', ['google_sheet_url', 'google_sheet_tab', 'google_sheet_service_account'])->pluck('value', 'key')
            : collect();
        $encrypted = $values->get('google_sheet_service_account');
        $json = $encrypted ? Crypt::decryptString($encrypted) : null;
        $account = $json ? json_decode($json, true) : null;

        return [
            'url' => $values->get('google_sheet_url'),
            'tab' => $values->get('google_sheet_tab') ?: 'Discharge',
            'containers_url' => $this->setting('google_container_sheet_url', 'https://docs.google.com/spreadsheets/d/118RTie2BvgajwYgIDPMNyUlR9QBL9vZyTan_Yw_QdTc/edit?gid=0#gid=0'),
            'service_account_json' => $json,
            'service_account_email' => is_array($account) ? ($account['client_email'] ?? null) : null,
        ];
    }

    public function publicSettings(): array
    {
        $settings = $this->settings();

        return [
            'url' => $settings['url'],
            'tab' => $settings['tab'],
            'containers_url' => $settings['containers_url'],
            'service_account_email' => $settings['service_account_email'],
            'has_service_account' => filled($settings['service_account_json']),
            'configured' => filled($settings['url']) && filled($settings['service_account_json']),
            'enabled' => filter_var($this->setting('google_sheet_enabled', '0'), FILTER_VALIDATE_BOOL),
            'interval_days' => max(1, (int) $this->setting('google_sheet_interval_days', '3')),
            'last_sync_at' => $this->setting('google_sheet_last_sync_at'),
            'last_sync_message' => $this->setting('google_sheet_last_sync_message'),
            'last_sync_report' => json_decode($this->setting('google_sheet_last_sync_report', '') ?? '', true) ?: null,
        ];
    }

    public function save(array $data): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'google_sheet_url'], ['value' => trim($data['url'])]);
        AppSetting::query()->updateOrCreate(['key' => 'google_sheet_tab'], ['value' => trim($data['tab'] ?: 'Discharge')]);
        AppSetting::query()->updateOrCreate(['key' => 'google_sheet_interval_days'], ['value' => (string) ($data['interval_days'] ?? 3)]);
        AppSetting::query()->updateOrCreate(['key' => 'google_sheet_enabled'], ['value' => ! empty($data['enabled']) ? '1' : '0']);
        if (filled($data['containers_url'] ?? null)) {
            AppSetting::query()->updateOrCreate(['key' => 'google_container_sheet_url'], ['value' => trim($data['containers_url'])]);
        }
        if (filled($data['service_account_json'] ?? null)) {
            AppSetting::query()->updateOrCreate(['key' => 'google_sheet_service_account'], ['value' => Crypt::encryptString(trim($data['service_account_json']))]);
        }
    }

    public function readValues(): array
    {
        $settings = $this->settings();
        return $this->fetchValues($settings['url'], $settings['tab'], true);
    }

    public function readContainerValues(): array
    {
        $settings = $this->settings();
        return $this->fetchValues($settings['containers_url'], null, false);
    }

    private function fetchValues(?string $url, ?string $tab, bool $normalizeVehicles): array
    {
        $settings = $this->settings();
        if (! filled($url) || ! filled($settings['service_account_json'])) {
            throw new RuntimeException('أدخل رابط Google Sheet ومفتاح حساب الخدمة من صفحة الإعدادات.');
        }
        $credentials = json_decode($settings['service_account_json'], true);
        if (! is_array($credentials) || ! filled($credentials['client_email'] ?? null) || ! filled($credentials['private_key'] ?? null)) {
            throw new RuntimeException('ملف حساب خدمة Google غير صالح؛ تحقق من JSON وحقول client_email و private_key.');
        }
        if (! preg_match('~docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)~', $url, $match)) {
            throw new RuntimeException('رابط Google Sheet غير صالح.');
        }

        $accessToken = $this->accessToken($credentials);
        if (! filled($tab)) {
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $query);
            parse_str($parts['fragment'] ?? '', $fragment);
            $gid = $query['gid'] ?? $fragment['gid'] ?? '0';
            $metadata = Http::withToken($accessToken)->acceptJson()->timeout(30)->get(
                'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($match[1]),
                ['fields' => 'sheets.properties(sheetId,title)'],
            );
            if (! $metadata->successful()) throw new RuntimeException($metadata->json('error.message') ?: 'تعذر قراءة أسماء أوراق Google Sheet.');
            $tab = collect($metadata->json('sheets', []))->map(fn ($sheet) => $sheet['properties'] ?? [])->first(fn ($properties) => (string) ($properties['sheetId'] ?? '') === (string) $gid)['title'] ?? null;
            if (! $tab) throw new RuntimeException('لم أجد ورقة Google Sheet المطابقة لمعرّف gid في الرابط.');
        }
        $range = "'".str_replace("'", "''", $tab)."'!A1:AD20000";
        $response = Http::withToken($accessToken)->acceptJson()->timeout(30)->get(
            'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($match[1]).'/values/'.rawurlencode($range),
            ['valueRenderOption' => 'FORMATTED_VALUE', 'majorDimension' => 'ROWS'],
        );
        if (! $response->successful()) {
            $message = $response->json('error.message') ?: 'تعذرت قراءة Google Sheet.';
            throw new RuntimeException($message.' تأكد من مشاركة الشيت مع حساب الخدمة بصلاحية Viewer.');
        }

        $values = $response->json('values', []);
        return $normalizeVehicles ? $this->normalizeVehicleRows($values) : $values;
    }

    public function writeCsv(array $rows): string
    {
        $path = tempnam(storage_path('app'), 'google-sheet-');
        if ($path === false || ($handle = fopen($path, 'w')) === false) {
            throw new RuntimeException('تعذر تجهيز بيانات الشيت للمعاينة.');
        }
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn ($value) => (string) $value, $row));
        }
        fclose($handle);

        return $path;
    }

    public function recordSync(string $message, bool $success, ?array $report = null): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'google_sheet_last_sync_message'], ['value' => ($success ? 'نجاح: ' : 'فشل: ').$message]);
        if ($success) {
            AppSetting::query()->updateOrCreate(['key' => 'google_sheet_last_sync_at'], ['value' => now()->toDateTimeString()]);
            if ($report) AppSetting::query()->updateOrCreate(['key' => 'google_sheet_last_sync_report'], ['value' => json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }

    public function syncIsDue(): bool
    {
        $settings = $this->publicSettings();
        if (! $settings['enabled'] || ! $settings['configured']) return false;
        if (! $settings['last_sync_at']) return true;

        return Carbon::parse($settings['last_sync_at'])->addDays($settings['interval_days'])->isPast();
    }

    private function accessToken(array $credentials): string
    {
        $now = time();
        $encode = fn (array $value) => rtrim(strtr(base64_encode(json_encode($value, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $header = $encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $claims = $encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets.readonly',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]);
        $unsigned = $header.'.'.$claims;
        $privateKey = openssl_pkey_get_private($credentials['private_key']);
        if ($privateKey === false || ! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('تعذر توقيع طلب Google. تحقق من مفتاح حساب الخدمة.');
        }
        $assertion = $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        $response = Http::asForm()->acceptJson()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion,
        ]);
        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException($response->json('error_description') ?: 'فشل تسجيل الدخول إلى Google بحساب الخدمة.');
        }

        return $response->json('access_token');
    }

    private function normalizeVehicleRows(array $rows): array
    {
        $normalized = [];
        $carry = [1 => '', 4 => '', 5 => '', 10 => ''];
        foreach ($rows as $row) {
            $row = array_pad(array_slice($row, 0, 30), 30, '');
            $empty = collect($row)->every(fn ($value) => trim((string) $value) === '');
            if ($empty) { $carry = [1 => '', 4 => '', 5 => '', 10 => '']; $normalized[] = $row; continue; }
            $isHeader = mb_strtoupper(trim((string) ($row[2] ?? ''))) === 'VEHICLS' && mb_strtoupper(trim((string) ($row[3] ?? ''))) === 'VIN';
            if ($isHeader) { $carry = [1 => '', 4 => '', 5 => '', 10 => '']; $normalized[] = $row; continue; }
            foreach ([1, 4, 5, 10] as $index) {
                if (trim((string) $row[$index]) !== '') $carry[$index] = $row[$index];
                elseif ($carry[$index] !== '') $row[$index] = $carry[$index];
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    private function setting(string $key, ?string $default = null): ?string
    {
        return Schema::hasTable('app_settings') ? AppSetting::query()->where('key', $key)->value('value') ?? $default : $default;
    }
}
