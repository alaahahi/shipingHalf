<?php

namespace App\Services;

use App\Models\VehicleLocation;
use Illuminate\Support\Collection;

/** Picks the "في الطريق <معبر>" location that belongs to a border crossing name. */
class CrossingLocationResolver
{
    /** @var Collection<string, VehicleLocation> keyed by the normalised location name */
    private Collection $roads;

    public function __construct()
    {
        $this->roads = VehicleLocation::where('enabled', true)->get()->keyBy(fn ($location) => $this->key($location->name_ar));
    }

    public function resolve(?string $crossing): ?VehicleLocation
    {
        $crossing = $this->key((string) $crossing);

        return $crossing === '' ? null : $this->roads->get($this->key('في الطريق '.$crossing));
    }

    public static function sameName(?string $a, ?string $b): bool
    {
        return self::keyFor((string) $a) === self::keyFor((string) $b);
    }

    public function same(?string $a, ?string $b): bool
    {
        return self::keyFor((string) $a) === self::keyFor((string) $b);
    }

    private function key(string $name): string
    {
        return self::keyFor($name);
    }

    /** Spelling-insensitive key: "إبراهيم الخليل" and "ابراهيم خليل" give the same one. */
    public static function keyFor(string $name): string
    {
        $words = array_filter(explode(' ', VehicleSearch::normalize($name)));

        return implode(' ', array_map(fn ($word) => mb_strlen($word) > 3 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word, $words));
    }
}
