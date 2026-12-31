<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\TraderAlias;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DocumentScanController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'documents' => ['required', 'array', 'min:1', 'max:20'],
            'documents.*.name' => ['required', 'string', 'max:255'],
            'documents.*.text' => ['required', 'string', 'max:1000000'],
        ]);

        $vehicles = Vehicle::query()->with('trader')->get();
        $traders = Trader::query()->get(['id', 'name', 'phone']);

        return response()->json([
            'traders' => $traders,
            'documents' => collect($data['documents'])->map(function (array $document) use ($vehicles, $traders) {
                $vins = $this->extractVins($document['text']);
                $companies = $this->extractCompanies($document['text']);

                return [
                    'name' => $document['name'],
                    'companies' => collect($companies)->map(fn (string $company) => [
                        'detected' => $company,
                        'match' => $this->bestTraderMatch($company, $traders),
                    ])->values(),
                    'vins' => collect($vins)->map(function (string $vin) use ($vehicles) {
                        $exact = $vehicles->first(fn (Vehicle $vehicle) => strtoupper($vehicle->vin) === $vin);
                        if ($exact) {
                            return ['vin' => $vin, 'status' => 'exact', 'distance' => 0, 'similarity' => 100, 'checksum_valid' => true, 'vehicle' => $this->vehicleData($exact)];
                        }

                        $nearest = $vehicles->map(fn (Vehicle $vehicle) => [
                            'vehicle' => $vehicle,
                            'distance' => levenshtein($vin, strtoupper($vehicle->vin)),
                        ])->sortBy('distance')->first();

                        $similarity = $nearest ? max(0, round((17 - $nearest['distance']) / 17 * 100)) : null;

                        return [
                            'vin' => $vin,
                            'status' => $nearest && $nearest['distance'] <= 4 ? 'similar' : 'missing',
                            'distance' => $nearest['distance'] ?? null,
                            'similarity' => $similarity,
                            'checksum_valid' => $this->hasValidVinChecksum($vin),
                            'vehicle' => $nearest ? $this->vehicleData($nearest['vehicle']) : null,
                        ];
                    })->filter(fn (array $item) => $item['checksum_valid'] || ($item['similarity'] ?? 0) >= 55)->values(),
                ];
            })->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'mode' => ['required', 'in:attach,confirm'],
            'trader_id' => ['nullable', 'exists:traders,id'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.vehicle_id' => ['required_if:mode,attach', 'integer', 'exists:vehicles,id'],
            'items.*.vin' => ['required', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
            'items.*.document_index' => ['required', 'integer', 'min:0', 'max:19'],
            'source_files' => ['required', 'array', 'min:1', 'max:20'],
            'source_files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:15360'],
        ]);

        $summary = DB::transaction(function () use ($data) {
            $trader = null;

            $created = 0;
            $attached = 0;

            foreach ($data['items'] as $item) {
                $vin = strtoupper($item['vin']);
                $source = $data['source_files'][$item['document_index']] ?? null;
                if (!$source) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['source_files' => 'الملف المطلوب غير موجود.']);
                }
                $vehicle = Vehicle::withTrashed()->whereRaw('UPPER(vin) = ?', [$vin])->first();
                if ($vehicle?->trashed() || ($data['mode'] === 'attach' && $vehicle?->id !== (int) $item['vehicle_id'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => "تعذر إرفاق الملف للشاصي $vin. تحقق من السيارات المحذوفة وأعد الفحص."]);
                }

                if (!$vehicle) {
                    if (empty($data['trader_id']) && blank($data['company_name'] ?? null)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['company_name' => 'اختر شركة للسيارة الجديدة.']);
                    }
                    $trader ??= filled($data['trader_id'] ?? null)
                        ? Trader::findOrFail($data['trader_id'])
                        : (TraderAlias::resolve($data['company_name']) ?? Trader::firstOrCreate(['name' => trim($data['company_name'])], ['opening_balance' => 0]));

                    $decoded = $this->decodeVin($vin);
                    $vehicle = Vehicle::create([
                        'trader_id' => $trader->id,
                        'vin' => $vin,
                        'stock_no' => $this->nextDocumentStock($vin),
                        'make' => $decoded['make'] ?: 'غير محدد',
                        'model' => $decoded['model'] ?: 'غير محدد',
                        'year' => $decoded['year'],
                        'entry_date' => now('Asia/Baghdad')->toDateString(),
                        'purchase_price' => 0,
                        'status' => 'purchased',
                    ]);
                    $created++;
                }

                if (! $vehicle->attachments()->where('original_name', $source->getClientOriginalName())->where('size', $source->getSize())->exists()) {
                    $vehicle->attachments()->create([
                        'original_name' => $source->getClientOriginalName(),
                        'path' => $source->store('vehicle-attachments/'.$vehicle->id),
                        'mime_type' => $source->getMimeType() ?: 'application/octet-stream',
                        'size' => $source->getSize(),
                    ]);
                    $attached++;
                }
            }

            return ['created' => $created, 'attached' => $attached, 'skipped' => count($data['items']) - $attached];
        });

        return response()->json($summary);
    }

    private function decodeVin(string $vin): array
    {
        try {
            $response = Http::acceptJson()->timeout(8)->retry(1, 150)->get(
                "https://vpic.nhtsa.dot.gov/api/vehicles/decodevinvalues/{$vin}",
                ['format' => 'json'],
            );
            $decoded = $response->successful() ? ($response->json('Results.0') ?? []) : [];

            return [
                'make' => trim((string) (($decoded['Make'] ?? '') ?: ($decoded['Manufacturer'] ?? ''))),
                'model' => trim((string) ($decoded['Model'] ?? '')),
                'year' => filter_var($decoded['ModelYear'] ?? null, FILTER_VALIDATE_INT) ?: null,
            ];
        } catch (\Throwable) {
            return ['make' => '', 'model' => '', 'year' => null];
        }
    }

    private function nextDocumentStock(string $vin): string
    {
        $base = 'DOC-'.substr($vin, -8);
        $stock = $base;
        $suffix = 2;
        while (Vehicle::withTrashed()->where('stock_no', $stock)->exists()) {
            $stock = $base.'-'.$suffix++;
        }

        return $stock;
    }

    private function extractVins(string $text): array
    {
        preg_match_all('/[A-Z0-9]{17,25}/i', strtoupper($text), $matches);
        $candidates = collect($matches[0] ?? [])->map(fn (string $run) => substr($run, 0, 17));

        return $candidates
            ->map(fn (string $vin) => strtoupper($vin))
            ->map(fn (string $vin) => strtr($vin, ['I' => '1', 'O' => '0', 'Q' => '0']))
            ->filter(fn (string $vin) => preg_match_all('/[A-Z]/', $vin) >= 4 && preg_match_all('/\d/', $vin) >= 4)
            ->unique()->values()->all();
    }

    private function extractCompanies(string $text): array
    {
        return collect(preg_split('/\R/u', $text) ?: [])
            ->map(fn (string $line) => trim(preg_replace('/\s+/u', ' ', $line) ?? ''))
            ->filter(fn (string $line) => mb_strlen($line) >= 5 && mb_strlen($line) <= 120)
            ->filter(fn (string $line) => preg_match('/\b(COMPANY|CO\.?|LTD\.?|LLC|INC\.?)\b|ŞTİ|ŞIRKET|شركة|کۆمپانیا/iu', $line))
            ->map(function (string $line) {
                if (preg_match('/^(.*?\b(?:COMPANY|CO\.?|LTD\.?|LLC|INC\.?)\b)/iu', $line, $match)) {
                    return trim($match[1]);
                }

                return $line;
            })
            ->unique()->take(5)->values()->all();
    }

    private function hasValidVinChecksum(string $vin): bool
    {
        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return false;
        }
        $values = [
            'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8,
            'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4, 'N' => 5, 'P' => 7, 'R' => 9,
            'S' => 2, 'T' => 3, 'U' => 4, 'V' => 5, 'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
        ];
        $weights = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        foreach (str_split($vin) as $index => $character) {
            $value = ctype_digit($character) ? (int) $character : ($values[$character] ?? -1);
            if ($value < 0) {
                return false;
            }
            $sum += $value * $weights[$index];
        }
        $expected = $sum % 11 === 10 ? 'X' : (string) ($sum % 11);

        return $vin[8] === $expected;
    }

    private function bestTraderMatch(string $company, $traders): ?array
    {
        if ($target = TraderAlias::resolve($company)) {
            return $target->only(['id', 'name', 'phone']) + ['score' => 100];
        }
        $needle = $this->normaliseCompany($company);
        $best = $traders->map(function (Trader $trader) use ($needle) {
            similar_text($needle, $this->normaliseCompany($trader->name), $score);

            return ['id' => $trader->id, 'name' => $trader->name, 'phone' => $trader->phone, 'score' => round($score)];
        })->sortByDesc('score')->first();

        return $best && $best['score'] >= 45 ? $best : null;
    }

    private function normaliseCompany(string $value): string
    {
        $value = mb_strtoupper($value);
        $value = preg_replace('/\b(COMPANY|CO|LTD|LLC|INC)\b|ŞTİ|ŞIRKET|شركة|کۆمپانیا/iu', '', $value) ?? $value;

        return preg_replace('/[^\pL\pN]+/u', '', $value) ?? $value;
    }

    private function vehicleData(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id, 'vin' => $vehicle->vin, 'stock_no' => $vehicle->stock_no,
            'make' => $vehicle->make, 'model' => $vehicle->model, 'year' => $vehicle->year,
            'trader' => $vehicle->trader ? ['id' => $vehicle->trader->id, 'name' => $vehicle->trader->name] : null,
        ];
    }
}
