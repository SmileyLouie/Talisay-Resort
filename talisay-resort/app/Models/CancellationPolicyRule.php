<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CancellationPolicyRule extends Model
{
    protected $table = 'cancellation_policy_rules';

    protected $fillable = [
        'label',
        'min_days_before',
        'max_days_before',
        'refund_percent',
        'applies_to',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'min_days_before' => 'integer',
            'max_days_before' => 'integer',
            'refund_percent'  => 'integer',
            'is_active'       => 'boolean',
            'sort_order'      => 'integer',
        ];
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    /**
     * Find the matching active rule for a given unit type and days before arrival.
     */
    public static function matchFor(string $unitType, int $daysBefore): ?self
    {
        if (! static::ready()) {
            return null;
        }

        $daysBefore = max(0, $daysBefore);

        return static::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $unitType))
            ->where('min_days_before', '<=', $daysBefore)
            ->where(fn ($q) => $q->whereNull('max_days_before')->orWhere('max_days_before', '>=', $daysBefore))
            ->orderByDesc('min_days_before')
            ->first();
    }

    public function daysSummary(): string
    {
        if ($this->max_days_before === null) {
            return $this->min_days_before . '+ days before arrival';
        }
        if ($this->min_days_before === $this->max_days_before) {
            return $this->min_days_before . ' ' . ($this->min_days_before === 1 ? 'day' : 'days') . ' before arrival';
        }

        return $this->min_days_before . '–' . $this->max_days_before . ' days before arrival';
    }
}
