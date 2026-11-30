<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Schema;

class VehicleMessageTemplateService
{
    public const TYPES = ['registration', 'erbil_arrival'];

    public function templates(string $type = 'registration'): array
    {
        $defaults = $this->defaults()[$type] ?? $this->defaults()['registration'];

        if (! Schema::hasTable('app_settings')) {
            return $defaults;
        }

        $stored = AppSetting::query()
            ->whereIn('key', array_map(fn (string $locale) => $this->key($type, $locale), array_keys($defaults)))
            ->pluck('value', 'key');

        foreach ($defaults as $locale => $template) {
            $defaults[$locale] = $stored->get($this->key($type, $locale)) ?: $template;
        }

        return $defaults;
    }

    public function save(string $type, array $templates): void
    {
        abort_unless(in_array($type, self::TYPES, true), 422, 'نوع الرسالة غير صالح.');

        foreach ($templates as $locale => $template) {
            AppSetting::query()->updateOrCreate(
                ['key' => $this->key($type, $locale)],
                ['value' => trim($template)],
            );
        }
    }

    public function render(Vehicle $vehicle, string $locale, string $type = 'registration'): string
    {
        if ($locale === 'all') {
            return collect(['ar', 'ckb', 'en'])
                ->map(fn (string $language) => $this->render($vehicle, $language, $type))
                ->implode("\n\n━━━━━━━━━━━━\n\n");
        }

        $vehicle->loadMissing('trader');
        $templates = $this->templates($type);
        $template = $templates[$locale] ?? $templates['ar'];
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

        $message = str_replace(
            ['التاجر:', 'Trader:', 'بازرگان:'],
            ['الشركة:', 'Company:', 'کۆمپانیا:'],
            strtr($template, $values),
        );

        $message = str_replace(
            [
                'رقم VIN: '.$values['{vin}'], 'VIN: '.$values['{vin}'], 'ژمارەی VIN: '.$values['{vin}'],
                'السيارة: '.$values['{year}'].' '.$values['{make}'].' '.$values['{model}'],
                'Vehicle: '.$values['{year}'].' '.$values['{make}'].' '.$values['{model}'],
                'ئۆتۆمبێل: '.$values['{year}'].' '.$values['{make}'].' '.$values['{model}'],
            ],
            [
                $values['{vin}'], $values['{vin}'], $values['{vin}'],
                $values['{make}'].' '.$values['{model}'].' '.$values['{year}'],
                $values['{make}'].' '.$values['{model}'].' '.$values['{year}'],
                $values['{make}'].' '.$values['{model}'].' '.$values['{year}'],
            ],
            $message,
        );

        $message = preg_replace('/^(?:معلومات السيارة|Vehicle information|زانیاری ئۆتۆمبێل):\s*\R?/mu', '', $message) ?? $message;
        $message = preg_replace('/^(?:رقم المخزون|Stock number|ژمارەی کۆگا):.*\R?/mu', '', $message) ?? $message;

        return preg_replace('/^(?:اللون|Color|ڕەنگ):\s*—\R?/mu', '', $message) ?? $message;
    }

    public function defaults(): array
    {
        return [
            'registration' => [
                'ar' => <<<'TEXT'
السادة أصحاب السيارات المحترمون،

رقم VIN: {vin}
السيارة: {year} {make} {model}
اللون: {color}
الشركة: {trader}

نود إعلامكم بأنه يمكن تسجيل السيارة باسم شركتكم أو باسم شركة من اختياركم، شريطة تسديد أجور النقل مسبقاً قبل إرسال السيارة إلى المنفذ الحدودي.

يرجى تسديد أجور النقل، وبخلاف ذلك سيتم إدخال السيارة باسم (شركة سلام جلال أيوب).

يرجى الرد بأسرع وقت ممكن لضمان استكمال الإجراءات دون تأخير. شكراً لتعاونكم.
TEXT,
                'en' => <<<'TEXT'
Dear Vehicle Owners,

VIN: {vin}
Vehicle: {year} {make} {model}
Color: {color}
Company: {trader}

Please be informed that you may register your vehicle under the name of your own company or a company of your choice, provided that the transportation cost is paid before the vehicle is sent to the border crossing.

Please pay the transportation cost; otherwise, the vehicle will be registered under the name of (Salam Jalal Ayoub Company).

Please let us know as soon as possible. Thank you for your cooperation.
TEXT,
                'ckb' => <<<'TEXT'
خاوەن ئۆتۆمبێلە بەڕێزەکان،

ژمارەی VIN: {vin}
ئۆتۆمبێل: {year} {make} {model}
ڕەنگ: {color}
کۆمپانیا: {trader}

ئاگادارتان دەکەینەوە کە دەتوانن ئۆتۆمبێلەکەتان بە ناوی کۆمپانیای خۆتان یان کۆمپانیایەکی دڵخواز تۆمار بکەن، بە مەرجێک پێش ناردنی ئۆتۆمبێل بۆ دەروازەی سنووری کرێی گواستنەوە بدرێت.

تکایە کرێی گواستنەوە واصل بکەن؛ ئەگەرنا ئۆتۆمبێلەکە بە ناوی (کۆمپانیای سەلام جەلال ئەیوب) تۆمار دەکرێت.

تکایە بە زووترین کات ئاگادارمان بکەنەوە. سوپاس بۆ هاوکاریتان.
TEXT,
            ],
            'erbil_arrival' => [
                'ar' => <<<'TEXT'
السيد صاحب السيارة المحترم،

نود إعلامكم بوصول سيارتكم إلى أربيل.

رقم VIN: {vin}
السيارة: {year} {make} {model}
اللون: {color}
الشركة: {trader}

يرجى التواصل معنا في أقرب وقت لاستكمال إجراءات الاستلام وتسديد المبالغ المستحقة إن وجدت.

شكراً لتعاونكم.
TEXT,
                'en' => <<<'TEXT'
Dear Vehicle Owner,

We would like to inform you that your vehicle has arrived in Erbil.

VIN: {vin}
Vehicle: {year} {make} {model}
Color: {color}
Company: {trader}

Please contact us as soon as possible to complete the collection procedures and settle any outstanding amount, if applicable.

Thank you for your cooperation.
TEXT,
                'ckb' => <<<'TEXT'
خاوەن ئۆتۆمبێلی بەڕێز،

ئاگادارت دەکەینەوە کە ئۆتۆمبێلەکەت گەیشتووەتە هەولێر.

ژمارەی VIN: {vin}
ئۆتۆمبێل: {year} {make} {model}
ڕەنگ: {color}
کۆمپانیا: {trader}

تکایە بە زووترین کات پەیوەندیمان پێوە بکە بۆ تەواوکردنی ڕێکارەکانی وەرگرتن و دانەوەی هەر بڕە پارەیەکی ماوە، ئەگەر هەبێت.

سوپاس بۆ هاوکاریت.
TEXT,
            ],
        ];
    }

    private function key(string $type, string $locale): string
    {
        return 'vehicle_message_'.$type.'_'.$locale;
    }
}
