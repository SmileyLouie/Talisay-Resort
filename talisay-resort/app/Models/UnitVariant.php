<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

#[Fillable(['slug', 'label', 'price_per_night', 'applies_to', 'is_deluxe', 'is_system', 'is_active', 'sort_order'])]

class UnitVariant extends Model
{
    protected function casts(): array
    {
        return [
            'price_per_night' => 'decimal:2',
            'is_deluxe' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderByRaw('LOWER(label) ASC')->orderBy('id');
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    public static function forKind(string $kind): \Illuminate\Support\Collection
    {
        if (! static::ready()) {
            return collect([
                (object) ['slug' => 'normal', 'label' => 'Normal', 'is_deluxe' => false],
                (object) ['slug' => 'premium', 'label' => 'Deluxe', 'is_deluxe' => true],
            ]);
        }

        return static::active()
            ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
            ->get();
    }

    public static function labelFor(?string $slug): string
    {
        $slug = trim((string) $slug);
        if ($slug === '') {
            return '';
        }
        if (static::ready()) {
            $label = static::query()->where('slug', $slug)->value('label');

            return $label !== null ? (string) $label : '';
        }
        if ($slug === 'premium') {
            return 'Deluxe';
        }
        if ($slug === 'normal') {
            return 'Normal';
        }

        return Str::headline($slug);
    }

    public static function isDeluxe(?string $slug): bool
    {
        $slug = trim((string) $slug);
        if ($slug === '') {
            return false;
        }
        if (static::ready()) {
            return (bool) static::query()->where('slug', $slug)->value('is_deluxe');
        }
        if ($slug === 'premium') {
            return true;
        }

        return (bool) preg_match('/deluxe|premium/i', $slug);
    }

    public static function activeSlugs(?string $kind = null): array
    {
        return static::forKind($kind ?: 'room')->pluck('slug')->all();
    }
}
