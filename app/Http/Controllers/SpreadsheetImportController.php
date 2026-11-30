<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\Trader;
use App\Models\Vehicle;
use App\Services\SpreadsheetReader;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SpreadsheetImportController extends Controller
{
    public function containers(Request $request, SpreadsheetReader $reader)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv', 'max:10240'],
            'documents' => ['nullable', 'array', 'max:20'],
            'documents.*' => ['file', 'mimes:pdf', 'max:20480'],
        ]);
        $file = $validated['file'];
        $documents = $validated['documents'] ?? [];
        try {
            $rows = $reader->rows($file->getRealPath(), $file->getClientOriginalExtension());
            [$headers, $rows] = $this->containerTable($rows);
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['file' => $exception->getMessage()]);
        }
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $missingContainerNo = 0;
        $locked = 0;
        $seenContainers = [];
        $unmatchedDocuments = 0;
        $attachedDocuments = 0;
        $documentUsage = [];
        DB::transaction(function () use ($headers, $rows, $documents, &$imported, &$updated, &$skipped, &$missingContainerNo, &$locked, &$seenContainers, &$unmatchedDocuments, &$attachedDocuments, &$documentUsage) {
            foreach ($rows as $row) {
                $data = $this->map($headers, $row);
                $number = $this->value($data, ['رقمالحاوية', 'containernumber', 'containerno', 'container', 'konteyner']);
                if (! $number) {
                    $missingContainerNo++;
                    continue;
                }
                $number = strtoupper(trim($number));
                if (isset($seenContainers[$number])) {
                    $skipped++;
                    continue;
                }
                $seenContainers[$number] = true;
                $booking = $this->identifier($this->value($data, ['رقمالحجز', 'bookingnumber', 'bookingno', 'booking', 'reference']));
                $container = Container::query()->where('container_no', $number)->first();
                if (! $container && $booking) {
                    $container = Container::query()->where('bill_of_lading', $booking)->first();
                }
                if ($container?->allocation_locked_at) {
                    $locked++;
                    continue;
                }
                $releaseStatus = strtoupper(trim((string) $this->value($data, ['blstatus', 'status', 'حالةbl'])));
                $containerData = [
                    'sequence_no' => $this->nullableNumber($this->value($data, ['تسلسل', 'sequence', 'sira', 'no'])) ?? ($container?->sequence_no ?? ((int) Container::max('sequence_no') + 1)),
                    'container_no' => $number,
                    'shipment_date' => $this->date($this->value($data, ['التاريخ', 'date', 'tarih', 'eta', 'estimatedtimeofarrival'])) ?? $container?->shipment_date,
                    'shipping_agent' => $this->value($data, ['الوكيل', 'shippingagent', 'acenta', 'carrier']) ?: ($container?->shipping_agent ?? 'KARAKUŞ'),
                    'bill_of_lading' => $this->identifier($booking) ?: ($container?->bill_of_lading),
                    'arf_date' => $this->date($this->value($data, ['تاريخarf', 'arfdate'])) ?? $container?->arf_date,
                    'status' => $releaseStatus === 'RELEASE' ? 'released' : ($releaseStatus === 'DRAFT' ? 'draft' : ($container?->status ?? 'draft')),
                ];
                if ($container) {
                    $container->update($containerData);
                    $updated++;
                } else {
                    $container = Container::create($containerData + ['paid_amount' => 0]);
                    $imported++;
                }
                foreach (['agent' => ['أجورالوكيل', 'agentfee', 'acenta2', 'acentaucreti'], 'mip' => ['mip'], 'demurrage' => ['demurrage', 'demuraj'], 'depot' => ['المخزن', 'depot', 'depo'], 'commission' => ['العمولة', 'commission', 'komisyon'], 'customs' => ['مصروفالجمارك', 'customs', 'gumrukmasraf']] as $category => $aliases) {
                    $amount = $this->number($this->value($data, $aliases));
                    if ($amount > 0) {
                        $container->expenses()->updateOrCreate(['category' => $category, 'description' => 'Excel import'], ['amount' => $amount, 'expense_date' => $container->shipment_date ?? now(), 'currency' => $container->currency]);
                    }
                }
                $matchedFiles = [];
                foreach ($documents as $documentIndex => $document) {
                    $fileName = pathinfo($document->getClientOriginalName(), PATHINFO_FILENAME);
                    $flatName = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $fileName) ?? '');
                    $flatContainer = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $number) ?? '');
                    $flatBooking = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $booking) ?? '');
                    if (($flatContainer !== '' && str_contains($flatName, $flatContainer)) || ($flatBooking !== '' && str_contains($flatName, $flatBooking))) {
                        $matchedFiles[] = $documentIndex;
                    }
                }
                if (count($documents) === 1 && $matchedFiles === []) {
                    $matchedFiles[] = array_key_first($documents);
                }
                if (count($documents) > 1 && $matchedFiles === []) {
                    $unmatchedDocuments++;
                }
                foreach ($matchedFiles as $documentIndex) {
                    $document = $documents[$documentIndex];
                    $signature = sha1($document->getClientOriginalName().'|'.$document->getSize());
                    if (isset($documentUsage[$signature])) {
                        continue;
                    }
                    $documentUsage[$signature] = true;
                    $alreadyAttached = $container->attachments()->where('original_name', $document->getClientOriginalName())->where('size', $document->getSize())->exists();
                    if ($alreadyAttached) {
                        continue;
                    }
                    $container->attachments()->create([
                        'original_name' => $document->getClientOriginalName(),
                        'path' => $document->store('container-attachments/'.$container->id),
                        'mime_type' => $document->getMimeType() ?: 'application/pdf',
                        'size' => $document->getSize(),
                    ]);
                    $attachedDocuments++;
                }
            }
        });

        $message = "اكتمل الاستيراد: {$imported} حاوية جديدة، {$updated} تحديث، {$skipped} مكرر، {$missingContainerNo} بلا رقم حاوية، {$locked} مقفلة تم تجاوزها، {$attachedDocuments} PDF مرفق، {$unmatchedDocuments} PDF بحاجة لربط يدوي.";

        return back()->with('success', $message);
    }

    public function vehicles(Request $request, SpreadsheetReader $reader)
    {
        $file = $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv', 'max:10240']])['file'];
        [$headers, $rows] = $this->vehicleTable($reader->rows($file->getRealPath(), $file->getClientOriginalExtension()));
        $unknown = Trader::firstOrCreate(['name' => 'غير محدد'], ['opening_balance' => 0]);
        $imported = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $data = $this->map($headers, $row);
            $vin = strtoupper(preg_replace('/[^A-HJ-NPR-Z0-9]/', '', $this->value($data, ['vin', 'رقمالشاصي']) ?? ''));
            $stock = $this->identifier($this->value($data, ['رقمالمخزون', 'stocknumber', 'stock', 'lot']));
            if (! $stock || strlen($vin) < 11 || Vehicle::withTrashed()->where(fn ($query) => $query->where('vin', $vin)->orWhere('stock_no', $stock))->exists()) {
                $skipped++;

                continue;
            }
            $traderName = $this->value($data, ['التاجر', 'trader', 'owner', 'المالك']);
            $trader = $traderName ? Trader::firstOrCreate(['name' => $traderName], ['opening_balance' => 0]) : $unknown;
            $traderPhone = $this->value($data, ['هاتفالتاجر', 'رقمالهاتف', 'traderphone', 'phone']);
            if ($traderPhone && ! $trader->phone) {
                $trader->update(['phone' => $traderPhone]);
            }
            $description = $this->value($data, ['وصفالسيارة', 'vehicledescription', 'vehicle', 'car']);
            [$descriptionMake, $descriptionModel] = $this->vehicleName($description);
            $containerNumber = $this->identifier($this->value($data, ['رقمالحاوية', 'containernumber', 'containerno', 'container']));
            $container = $containerNumber ? Container::firstOrCreate(['container_no' => $containerNumber], ['status' => 'draft']) : null;
            Vehicle::create([
                'stock_no' => $stock, 'vin' => $vin, 'trader_id' => $trader->id,
                'container_id' => $container && $container->vehicles()->count() < 4 ? $container->id : null,
                'lot_no' => $this->value($data, ['رقماللوت', 'lotnumber', 'lotno']),
                'make' => $this->value($data, ['الماركة', 'make', 'brand']) ?: $descriptionMake ?: 'غير محدد',
                'model' => $this->value($data, ['الموديل', 'model']) ?: $descriptionModel ?: 'غير محدد',
                'year' => $this->nullableNumber($this->value($data, ['السنة', 'year'])),
                'color' => $this->value($data, ['اللون', 'color']),
                'purchase_price' => $this->number($this->value($data, ['سعرالشراء', 'purchaseprice', 'price'])),
                'purchased_at' => $this->date($this->value($data, ['تاريخالشراء', 'purchasedate', 'date'])),
                'entry_date' => $this->date($this->value($data, ['تاريخالادخال', 'entrydate', 'enteredat'])),
                'container_opened_date' => $this->date($this->value($data, ['تاريخفتحالكونتير', 'تاريخفتحالحاوية', 'containeropeneddate', 'containeropendate'])),
                'border_arrival_date' => $this->date($this->value($data, ['تاريخالوصولللمعبر', 'borderarrivaldate', 'borderdate'])),
                'arrival_date' => $this->date($this->value($data, ['تاريخالوصول', 'arrivaldate', 'arrivedat'])),
            ]);
            $imported++;
        }

        return back()->with('success', "تم استيراد {$imported} سيارة، وتجاوز {$skipped} صف غير صالح أو مكرر.");
    }

    private function vehicleTable(array $rows): array
    {
        while ($rows !== [] && collect($rows[0])->every(fn ($value) => trim((string) $value) === '')) {
            array_shift($rows);
        }

        $first = $rows[0] ?? [];
        $normalized = collect($first)->map(fn ($value) => $this->normalize((string) $value));
        if ($normalized->contains(fn ($value) => in_array($value, ['vin', 'رقمالشاصي', 'stocknumber', 'رقمالمخزون'], true))) {
            return $this->table($rows);
        }

        return [['vehicledescription', 'vin', 'year', 'stocknumber', 'containernumber', 'trader'], $rows];
    }

    private function containerTable(array $rows): array
    {
        while ($rows !== [] && collect($rows[0])->every(fn ($value) => trim((string) $value) === '')) {
            array_shift($rows);
        }
        $first = $rows[0] ?? [];
        $normalized = collect($first)->map(fn ($value) => $this->normalize((string) $value));
        $knownHeaders = ['bookingnumber', 'containernumber', 'consignee', 'blstatus', 'billofladingfilelinks', 'eta', 'nejoumremarks'];
        if ($normalized->intersect($knownHeaders)->count() >= 2) {
            return $this->table($rows);
        }

        throw new \RuntimeException('لم أتعرف على عناوين ملف الحاويات. الأعمدة المتوقعة: Booking Number, Container Number, Consignee, BL STATUS, Bill of Lading file Links, ETA.');
    }

    private function table(array $rows): array
    {
        $headers = [];
        $seen = [];
        foreach (array_shift($rows) ?? [] as $header) {
            $normalized = $this->normalize((string) $header);
            $seen[$normalized] = ($seen[$normalized] ?? 0) + 1;
            $headers[] = $normalized.($seen[$normalized] > 1 ? $seen[$normalized] : '');
        }

        return [$headers, $rows];
    }

    private function map(array $headers, array $row): array
    {
        $result = [];
        foreach ($headers as $index => $header) {
            $result[$header] = trim((string) ($row[$index] ?? ''));
        }

        return $result;
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->lower()->replace([' ', '_', '-', '/', '.', 'ı', 'i̇', 'ö', 'ü', 'ş', 'ç', 'ğ'], ['', '', '', '', '', 'i', 'i', 'o', 'u', 's', 'c', 'g'])->toString();
    }

    private function value(array $data, array $aliases): ?string
    {
        foreach ($aliases as $alias) {
            $value = $data[$this->normalize($alias)] ?? null;
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function number(?string $value): float
    {
        return (float) preg_replace('/[^0-9.\-]/', '', str_replace(',', '.', $value ?? '0'));
    }

    private function nullableNumber(?string $value): ?int
    {
        return $value !== null && $value !== '' ? (int) $this->number($value) : null;
    }

    private function identifier(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }
        $value = trim($value);

        return preg_match('/^[0-9]+(?:\.[0-9]+)?E\+?[0-9]+$/i', $value)
            ? sprintf('%.0f', (float) $value)
            : preg_replace('/\.0$/', '', $value);
    }

    private function vehicleName(?string $description): array
    {
        $parts = preg_split('/\s+/', trim((string) $description), 2) ?: [];

        return [$parts[0] ?? null, $parts[1] ?? null];
    }

    private function date(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        $value = trim(str_replace("\u{00A0}", '', $value));
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $match)) {
            return Carbon::create((int) $match[1], (int) $match[2], (int) $match[3])->toDateString();
        }
        if (is_numeric($value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $value))->toDateString();
        }
        try {
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $value, $match)) {
                return Carbon::create((int) $match[3], (int) $match[2], (int) $match[1])->toDateString();
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
