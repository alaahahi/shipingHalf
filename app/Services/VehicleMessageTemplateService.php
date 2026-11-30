<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Schema;

class VehicleMessageTemplateService
{
    public const SETTING_PREFIX = 'vehicle_registration_message_';

    public function templates(): array
    {
        $defaults = $this->defaults();

        if (! Schema::hasTable('app_settings')) {
            return $defaults;
        }

        $stored = AppSetting::query()
            ->whereIn('key', array_map(fn (string $locale) => self::SETTING_PREFIX.$locale, array_keys($defaults)))
            ->pluck('value', 'key');

        foreach ($defaults as $locale => $template) {
            $defaults[$locale] = $stored->get(self::SETTING_PREFIX.$locale) ?: $template;
        }

        return $defaults;
    }

    public function save(array $templates): void
    {
        foreach ($templates as $locale => $template) {
            AppSetting::query()->updateOrCreate(
                ['key' => self::SETTING_PREFIX.$locale],
                ['value' => trim($template)],
            );
        }
    }

    public function render(Vehicle $vehicle, string $locale): string
    {
        $vehicle->loadMissing('trader');
        $template = $this->templates()[$locale] ?? $this->templates()['ar'];
        $values = [
            '{stock_no}' => $vehicle->stock_no ?: '—',
            '{vin}' => $vehicle->vin ?: '—',
            '{lot_no}' => $vehicle->lot_no ?: '—',
            '{make}' => $vehicle->make ?: '—',
            '{model}' => $vehicle->model ?: '—',
            '{year}' => (string) ($vehicle->year ?: '—'),
            '{color}' => $vehicle->color ?: '—',
            '{trader}' => $vehicle->trader?->name ?: '—',
        ];

        return strtr($template, $values);
    }

    public function defaults(): array
    {
        return [
            'ar' => <<<'TEXT'
السادة أصحاب السيارات المحترمون،

معلومات السيارة:
رقم المخزون: {stock_no}
رقم VIN: {vin}
السيارة: {year} {make} {model}
اللون: {color}
التاجر: {trader}

نود إعلامكم بأنه يمكن تسجيل السيارة باسم شركتكم أو باسم شركة من اختياركم، شريطة تسديد أجور النقل مسبقاً قبل إرسال السيارة إلى المنفذ الحدودي.

يرجى تسديد أجور النقل، وبخلاف ذلك سيتم إدخال السيارة باسم (شركة سلام جلال أيوب).

يرجى الرد بأسرع وقت ممكن لضمان استكمال الإجراءات دون تأخير. شكراً لتعاونكم.
TEXT,
            'en' => <<<'TEXT'
Dear Vehicle Owners,

Vehicle information:
Stock number: {stock_no}
VIN: {vin}
Vehicle: {year} {make} {model}
Color: {color}
Trader: {trader}

Please be informed that you may register your vehicle under the name of your own company or a company of your choice, provided that the transportation cost is paid before the vehicle is sent to the border crossing.

Please pay the transportation cost; otherwise, the vehicle will be registered under the name of (Salam Jalal Ayoub Company).

Please let us know as soon as possible. Thank you for your cooperation.
TEXT,
            'ckb' => <<<'TEXT'
خاوەن ئۆتۆمبێلە بەڕێزەکان،

زانیاری ئۆتۆمبێل:
ژمارەی کۆگا: {stock_no}
ژمارەی VIN: {vin}
ئۆتۆمبێل: {year} {make} {model}
ڕەنگ: {color}
بازرگان: {trader}

ئاگادارتان دەکەینەوە کە دەتوانن ئۆتۆمبێلەکەتان بە ناوی کۆمپانیای خۆتان یان کۆمپانیایەکی دڵخواز تۆمار بکەن، بە مەرجێک پێش ناردنی ئۆتۆمبێل بۆ دەروازەی سنووری کرێی گواستنەوە بدرێت.

تکایە کرێی گواستنەوە واصل بکەن؛ ئەگەرنا ئۆتۆمبێلەکە بە ناوی (کۆمپانیای سەلام جەلال ئەیوب) تۆمار دەکرێت.

تکایە بە زووترین کات ئاگادارمان بکەنەوە. سوپاس بۆ هاوکاریتان.
TEXT,
        ];
    }
}
