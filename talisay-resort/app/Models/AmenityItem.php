<?php

namespace App\Models;

use App\Support\AmenityDictionary;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'applies_to', 'icon', 'is_active', 'sort_order'])]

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

    public static function forKind(string $kind): \Illuminate\Support\Collection
    {
        $table = (new static)->getTable();
        if (! Schema::hasTable($table)) {
            return collect();
        }
        if (! Schema::hasColumn($table, 'applies_to')) {
            return static::active()->get();
        }

        return static::active()
            ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
            ->get();
    }

    /**
     * Ensure every amenity currently saved on rooms and cottages exists in amenity_items
     * with the matching applies_to ('room', 'cottage', or 'both').
     */
    public static function syncFromUnits(): int
    {
        $table = (new static)->getTable();
        if (! Schema::hasTable($table) || ! Schema::hasTable('accommodation_units')) {
            return 0;
        }
        $hasAppliesTo = Schema::hasColumn($table, 'applies_to');

        $seen = [];
        foreach (AccommodationUnit::query()->get(['unit_type', 'amenities']) as $unit) {
            $kind = $unit->unit_type === 'cottage' ? 'cottage' : 'room';
            foreach ((array) $unit->amenities as $raw) {
                $name = AmenityDictionary::normalizeName((string) $raw);
                $key = AmenityDictionary::canonicalKey($name);
                if ($key === '' || mb_strlen($name) < 2) {
                    continue;
                }
                if (! isset($seen[$key])) {
                    $seen[$key] = ['name' => $name, 'room' => false, 'cottage' => false];
                }
                $seen[$key][$kind] = true;
            }
        }

        $created = 0;
        $nextOrder = (int) static::query()->max('sort_order') + 1;

        foreach ($seen as $entry) {
            $applies = ($entry['room'] && $entry['cottage'])
                ? 'both'
                : ($entry['cottage'] ? 'cottage' : 'room');

            $existing = static::findDuplicate($entry['name']);
            if ($existing) {
                if ($hasAppliesTo && $existing->applies_to !== $applies && $existing->applies_to !== 'both') {
                    if (($existing->applies_to === 'room' && $entry['cottage']) || ($existing->applies_to === 'cottage' && $entry['room'])) {
                        $existing->update(['applies_to' => 'both']);
                    }
                }
                continue;
            }

            $attrs = [
                'name' => $entry['name'],
                'icon' => 'bi-check2-square',
                'is_active' => true,
                'sort_order' => $nextOrder++,
            ];
            if ($hasAppliesTo) {
                $attrs['applies_to'] = $applies;
            }
            static::create($attrs);
            $created++;
        }

        return $created;
    }
}
