<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TraderAlias extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    public static function keyFor(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    public static function remember(Trader $target, string $name): void
    {
        $alias = self::firstOrCreate(
            ['type' => $target->type, 'normalized_name' => self::keyFor($name)],
            ['trader_id' => $target->id, 'name' => trim($name)]
        );
        if ((int) $alias->trader_id !== (int) $target->id) {
            throw ValidationException::withMessages(['alias' => 'الاسم القديم مرتبط بسجل آخر.']);
        }
    }

    public static function resolve(string $name, bool $companyOnly = false): ?Trader
    {
        $ids = self::where('normalized_name', self::keyFor($name))->pluck('trader_id', 'type');
        $id = $companyOnly ? $ids->get('company') : ($ids->get('trader') ?? $ids->get('company'));

        return $id ? Trader::find($id) : null;
    }
}
