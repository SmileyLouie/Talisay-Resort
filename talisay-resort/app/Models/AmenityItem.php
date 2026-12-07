<?php

namespace App\Models;

use App\Support\AmenityDictionary;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'icon', 'is_active', 'sort_order'])]

class AmenityItem extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $item->name = AmenityDictionary::normalizeName((string) $item->name);
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderByRaw('LOWER(name) ASC');
    }

    public static function findDuplicate(string $name, ?int $ignoreId = null): ?self
    {
        $targetKey = AmenityDictionary::canonicalKey($name);
        if ($targetKey === '' || ! Schema::hasTable((new static)->getTable())) {
            return null;
        }

        return static::query()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get()
            ->first(fn (self $existing) => AmenityDictionary::canonicalKey((string) $existing->name) === $targetKey);
    }

    public static function catalog(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable((new static)->getTable())) {
            return collect();
        }

        return static::active()->get();
    }
}
