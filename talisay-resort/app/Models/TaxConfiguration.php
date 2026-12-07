<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaxConfiguration extends Model
{
    use HasFactory;

    public const TYPE_VAT = 'vat';
    public const TYPE_NON_VAT = 'non_vat';
    public const TYPE_OTHER = 'other';

    public const METHOD_INCLUSIVE = 'inclusive';
    public const METHOD_EXCLUSIVE = 'exclusive';

    protected $fillable = [
        'tax_name',
        'description',
        'registration_type',
        'vat_rate',
        'pricing_method',
        'is_active',
        'effective_from',
        'business_name',
        'business_address',
        'tin',
        'notes',
        'change_summary',
        'taxable_items',
        'exempt_items',
        'zero_rated_items',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'vat_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'taxable_items' => 'array',
            'exempt_items' => 'array',
            'zero_rated_items' => 'array',
        ];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVatRegistered(): bool
    {
        return $this->registration_type === self::TYPE_VAT;
    }

    public function chargesGuestVat(): bool
    {
        return $this->isVatRegistered() && (float) $this->vat_rate > 0;
    }

    public function registrationLabel(): string
    {
        return match ($this->registration_type) {
            self::TYPE_VAT => 'VAT registered',
            self::TYPE_OTHER => 'Other tax classification',
            default => 'Non-VAT registered',
        };
    }
}
