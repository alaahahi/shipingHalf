<?php

namespace App\Http\Controllers;

use App\Models\Trader;
use App\Models\Vehicle;
use Illuminate\Http\Request;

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
                            return ['vin' => $vin, 'status' => 'exact', 'distance' => 0, 'vehicle' => $this->vehicleData($exact)];
                        }

                        $nearest = $vehicles->map(fn (Vehicle $vehicle) => [
                            'vehicle' => $vehicle,
                            'distance' => levenshtein($vin, strtoupper($vehicle->vin)),
                        ])->sortBy('distance')->first();

                        return [
                            'vin' => $vin,
                            'status' => $nearest && $nearest['distance'] <= 4 ? 'similar' : 'missing',
                            'distance' => $nearest['distance'] ?? null,
                            'similarity' => $nearest ? max(0, round((17 - $nearest['distance']) / 17 * 100)) : null,
                            'vehicle' => $nearest ? $this->vehicleData($nearest['vehicle']) : null,
                        ];
                    })->values(),
                ];
            })->values(),
        ]);
    }

    private function extractVins(string $text): array
    {
        preg_match_all('/[A-Z0-9]{17,25}/i', strtoupper($text), $matches);
        $candidates = collect($matches[0] ?? [])->map(fn (string $run) => substr($run, 0, 17));

        return $candidates
            ->map(fn (string $vin) => strtoupper($vin))
            ->filter(fn (string $vin) => preg_match_all('/[A-Z]/', $vin) >= 4 && preg_match_all('/\d/', $vin) >= 4)
            ->unique()->values()->all();
    }

    private function extractCompanies(string $text): array
    {
        return collect(preg_split('/\R/u', $text) ?: [])
            ->map(fn (string $line) => trim(preg_replace('/\s+/u', ' ', $line) ?? ''))
            ->filter(fn (string $line) => mb_strlen($line) >= 5 && mb_strlen($line) <= 120)
            ->filter(fn (string $line) => preg_match('/\b(COMPANY|CO\.?|LTD\.?|LLC|INC\.?)\b|ŞTİ|ŞIRKET|شركة|کۆمپانیا/iu', $line))
            ->unique()->take(5)->values()->all();
    }

    private function bestTraderMatch(string $company, $traders): ?array
    {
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
