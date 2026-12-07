<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Discount extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'name',
        'code',
        'type',
        'value',
        'applies_to',
        'min_amount',
        'valid_from',
        'valid_until',
        'requires_id',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'requires_id' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('discounts');
        } catch (\Throwable) {
            return false;
        }
    }

    public function isCurrentlyValid(?Carbon $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $today = ($at ?? now())->startOfDay();
        if ($this->valid_from && $today->lt($this->valid_from->copy()->startOfDay())) {
            return false;
        }
        if ($this->valid_until && $today->gt($this->valid_until->copy()->startOfDay())) {
            return false;
        }

        return true;
    }

    public function scopeActiveValid($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today));
    }

    public function formattedValue(): string
    {
        $val = (float) $this->value;
        if ($this->type === self::TYPE_FIXED) {
            return '₱'.number_format($val, 2);
        }

        return rtrim(rtrim(number_format($val, 2), '0'), '.').'%';
    }

    public function appliesToLabel(): string
    {
        return match ($this->applies_to) {
            'room' => 'Rooms only',
            'cottage' => 'Cottages only',
            'activity' => 'Activities only',
            default => 'All bookings',
        };
    }

    /**
     * Convert this discount into the array shape PriceBreakdownService::calculate() expects.
     */
    public function toBreakdownParam(float $subtotal): ?array
    {
        if (! $this->isCurrentlyValid()) {
            return null;
        }
        if ((float) $this->min_amount > 0 && $subtotal < (float) $this->min_amount) {
            return null;
        }

        return [
            'id' => $this->id,
            'label' => $this->name.' ('.$this->formattedValue().')',
            'type' => $this->type === self::TYPE_FIXED ? 'fixed' : 'percent',
            'value' => (float) $this->value,
        ];
    }

    public function computeAmount(float $subtotal): float
    {
        if ($subtotal <= 0 || ! $this->isCurrentlyValid()) {
            return 0.0;
        }
        if ((float) $this->min_amount > 0 && $subtotal < (float) $this->min_amount) {
            return 0.0;
        }
        if ($this->type === self::TYPE_FIXED) {
            return round(min($subtotal, max(0.0, (float) $this->value)), 2);
        }
        $pct = min(100.0, max(0.0, (float) $this->value));

        return round($subtotal * ($pct / 100), 2);
    }
}
