<?php

namespace App\Services;

use Fuse\Fuse;
use Illuminate\Database\Eloquent\Builder;

class VehicleSearch
{
    private const FIELD_WEIGHTS = [
        'stock_no' => 1.0, 'vin' => 1.0, 'container_no' => 0.9, 'bill_of_lading' => 0.8,
        'make' => 0.8, 'model' => 0.8, 'trader' => 0.8, 'consignee' => 0.7, 'phone' => 0.7,
        'year' => 0.6, 'color' => 0.5, 'location' => 0.5, 'source' => 0.4, 'crossing_point' => 0.4,
        'destination' => 0.4, 'driver' => 0.4,
    ];

    private const WORD_FIELDS = ['make', 'model', 'trader', 'consignee', 'color', 'location', 'source', 'crossing_point', 'destination', 'driver'];

    private const FUZZY_PENALTY = 0.6;

    public static function normalize(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text));
        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ی' => 'ي', 'ې' => 'ي', 'ئ' => 'ي', 'ێ' => 'ي',
            'ة' => 'ه', 'ە' => 'ه', 'ؤ' => 'و', 'ۆ' => 'و', 'ک' => 'ك', 'گ' => 'ك', 'ڕ' => 'ر', 'ڵ' => 'ل', 'ڤ' => 'ف',
            'پ' => 'ب', 'چ' => 'ج', 'ژ' => 'ز',
        ]);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /** @return list<int>|null Matching ids, best match first; null when there is nothing to search for. */
    public function ids(string $term, Builder $scope): ?array
    {
        $tokens = array_values(array_unique(array_filter(explode(' ', self::normalize($term)), fn ($token) => $token !== '')));
        if (! $tokens) return null;

        $records = $this->records($scope);
        if ($this->isIdentifierList($tokens)) return $this->idsFromList($tokens, $records);

        $forms = $this->expandTokens($tokens, $records);

        $scored = [];
        foreach ($records as $id => $fields) {
            $total = 0.0;
            foreach ($forms as $variants) {
                $best = 0.0;
                foreach ($fields as $name => $text) {
                    if ($text === '') continue;
                    foreach ($variants as $variant => $penalty) {
                        $position = strpos($text, (string) $variant);
                        if ($position === false) continue;
                        $atWordStart = $position === 0 || $text[$position - 1] === ' ';
                        $best = max($best, self::FIELD_WEIGHTS[$name] * $penalty * ($atWordStart ? 1.15 : 1.0));
                    }
                }
                if ($best === 0.0) continue 2;
                $total += $best;
            }
            $scored[$id] = $total;
        }

        uksort($scored, fn ($a, $b) => $scored[$b] <=> $scored[$a] ?: $b <=> $a);

        return array_keys($scored);
    }

    /** A pasted list: two or more words that all look like VINs, containers, BLs or stock numbers. */
    private function isIdentifierList(array $tokens): bool
    {
        if (count($tokens) < 2) return false;
        foreach ($tokens as $token) {
            if (strlen($token) < 6 || ! preg_match('/^[a-z0-9]+$/', $token) || ! preg_match('/\d/', $token)) return false;
        }

        return true;
    }

    /** Any listed identifier may match, so one unknown VIN never hides the others; results follow the pasted order. */
    private function idsFromList(array $tokens, array $records): array
    {
        $firstMatch = [];
        foreach ($records as $id => $fields) {
            foreach ($tokens as $position => $token) {
                foreach (['vin', 'container_no', 'stock_no', 'bill_of_lading'] as $name) {
                    if (str_contains($fields[$name], $token)) {
                        $firstMatch[$id] = $position;
                        continue 3;
                    }
                }
            }
        }

        uksort($firstMatch, fn ($a, $b) => $firstMatch[$a] <=> $firstMatch[$b] ?: $b <=> $a);

        return array_keys($firstMatch);
    }

    /** Keeps the query in relevance order for small result sets and lets the caller's own order decide for large ones. */
    public function constrain(Builder $query, array $ids, bool $byRelevance = true): Builder
    {
        $query->whereIntegerInRaw('vehicles.id', $ids);
        if ($byRelevance && $ids && count($ids) <= 300) {
            $cases = '';
            foreach ($ids as $position => $id) $cases .= ' WHEN '.(int) $id.' THEN '.$position;
            $query->reorder()->orderByRaw('CASE vehicles.id'.$cases.' END');
        }

        return $query;
    }

    /** @return array<int, array<string, string>> */
    private function records(Builder $scope): array
    {
        $vehicles = $scope->clone()->reorder()->with([
            'trader:id,name,phone', 'consigneeTrader:id,name,phone', 'container:id,container_no,bill_of_lading', 'location:id,name_ar,name_en',
        ])->get(['id', 'stock_no', 'vin', 'make', 'model', 'year', 'color', 'bill_of_lading', 'source', 'crossing_point', 'destination', 'consignee_name', 'internal_driver_name', 'trader_id', 'consignee_trader_id', 'container_id', 'vehicle_location_id']);

        $records = [];
        foreach ($vehicles as $vehicle) {
            $records[$vehicle->id] = [
                'stock_no' => self::normalize($vehicle->stock_no),
                'vin' => self::normalize($vehicle->vin),
                'container_no' => self::normalize($vehicle->container?->container_no),
                'bill_of_lading' => self::normalize($vehicle->bill_of_lading.' '.$vehicle->container?->bill_of_lading),
                'make' => self::normalize($vehicle->make),
                'model' => self::normalize($vehicle->model),
                'trader' => self::normalize($vehicle->trader?->name),
                'consignee' => self::normalize($vehicle->consigneeTrader?->name.' '.$vehicle->consignee_name),
                'phone' => $this->phones($vehicle->trader?->phone, $vehicle->trader?->phone2, $vehicle->consigneeTrader?->phone, $vehicle->consigneeTrader?->phone2),
                'year' => self::normalize((string) $vehicle->year),
                'color' => self::normalize($vehicle->color),
                'location' => self::normalize($vehicle->location?->name_ar.' '.$vehicle->location?->name_en),
                'source' => self::normalize($vehicle->source),
                'crossing_point' => self::normalize($vehicle->crossing_point),
                'destination' => self::normalize($vehicle->destination),
                'driver' => self::normalize($vehicle->internal_driver_name),
            ];
        }

        return $records;
    }

    private function phones(?string ...$numbers): string
    {
        $forms = [];
        foreach ($numbers as $number) {
            $digits = preg_replace('/\D+/', '', (string) $number) ?? '';
            if ($digits === '') continue;
            $forms[] = $digits;
            if (str_starts_with($digits, '00964')) $forms[] = '0'.substr($digits, 5);
            elseif (str_starts_with($digits, '964')) $forms[] = '0'.substr($digits, 3);
        }

        return implode(' ', array_unique($forms));
    }

    /**
     * Each query word becomes the word itself plus, for names, the closest spellings that really exist in the data.
     *
     * @param  list<string>  $tokens
     * @return array<int, array<string, float>> variant => score multiplier, per token
     */
    private function expandTokens(array $tokens, array $records): array
    {
        $needFuzzy = array_filter($tokens, fn ($token) => mb_strlen($token) >= 4 && ! ctype_digit($token));
        $fuse = null;
        if ($needFuzzy) {
            $vocabulary = [];
            foreach ($records as $fields) {
                foreach (self::WORD_FIELDS as $name) {
                    foreach (explode(' ', $fields[$name]) as $word) {
                        if (mb_strlen($word) >= 3 && ! ctype_digit($word)) $vocabulary[$word] = true;
                    }
                }
            }
            $fuse = new Fuse(array_keys($vocabulary), ['threshold' => 0.34, 'ignoreLocation' => true, 'minMatchCharLength' => 3]);
        }

        $forms = [];
        foreach ($tokens as $token) {
            $variants = [$token => 1.0];
            if ($fuse && isset($needFuzzy[array_search($token, $tokens, true)])) {
                foreach (array_slice($fuse->search($token), 0, 8) as $hit) {
                    $variants[(string) $hit['item']] ??= self::FUZZY_PENALTY;
                }
            }
            $forms[] = $variants;
        }

        return $forms;
    }
}
