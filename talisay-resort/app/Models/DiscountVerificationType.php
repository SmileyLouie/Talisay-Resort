<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DiscountVerificationType extends Model
{
    protected $table = 'discount_verification_types';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name, '_') ?: 'verification_doc';
        $base = substr($base, 0, 80);
        $slug = $base;
        $i = 2;
        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '_' . $i++;
        }

        return $slug;
    }

    public static function activeList()
    {
        if (! static::ready()) {
            return collect();
        }

        return static::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderByRaw('LOWER(name) ASC')
            ->get();
    }
}
