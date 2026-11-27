<?php

namespace App\Services\Tax;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\TaxConfiguration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TaxConfigurationService
{
    public function current(): TaxConfiguration
    {
        $active = TaxConfiguration::query()
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($active) {
            return $active;
        }

        return $this->defaultConfiguration();
    }

    public function defaultConfiguration(): TaxConfiguration
    {
        $config = new TaxConfiguration([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_NON_VAT,
            'vat_rate' => 12.00,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
            'business_name' => SystemSetting::get('resort_name', 'Talisay Beach Resort'),
            'business_address' => SystemSetting::get('resort_address'),
            'tin' => null,
            'notes' => 'Default Non-VAT configuration. Guests are not charged 12% VAT until an administrator sets VAT registration.',
        ]);
        $config->id = 0;

        return $config;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?int $actorId = null): TaxConfiguration
    {
        $actorId = $actorId ?? Auth::id();
        $previous = TaxConfiguration::query()->where('is_active', true)->orderByDesc('id')->first();

        return DB::transaction(function () use ($data, $actorId, $previous) {
            TaxConfiguration::query()->where('is_active', true)->update(['is_active' => false]);

            $config = TaxConfiguration::create([
                'tax_name' => $data['tax_name'] ?? 'VAT',
                'description' => $data['description'] ?? null,
                'registration_type' => $data['registration_type'] ?? TaxConfiguration::TYPE_NON_VAT,
                'vat_rate' => (float) ($data['vat_rate'] ?? 12),
                'pricing_method' => $data['pricing_method'] ?? TaxConfiguration::METHOD_INCLUSIVE,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'effective_from' => $data['effective_from'] ?? now()->toDateString(),
                'business_name' => $data['business_name'] ?? SystemSetting::get('resort_name'),
                'business_address' => $data['business_address'] ?? SystemSetting::get('resort_address'),
                'tin' => $data['tin'] ?? null,
                'notes' => $data['notes'] ?? null,
                'taxable_items' => $data['taxable_items'] ?? ['accommodation', 'activity', 'fee'],
                'exempt_items' => $data['exempt_items'] ?? [],
                'zero_rated_items' => $data['zero_rated_items'] ?? [],
                'created_by' => $actorId,
            ]);

            AuditLog::log(
                'tax_configuration_updated',
                $config,
                $previous?->only([
                    'tax_name', 'description', 'registration_type', 'vat_rate', 'pricing_method',
                    'business_name', 'business_address', 'tin', 'effective_from',
                    'taxable_items', 'exempt_items', 'zero_rated_items', 'is_active',
                ]),
                $config->only([
                    'tax_name', 'description', 'registration_type', 'vat_rate', 'pricing_method',
                    'business_name', 'business_address', 'tin', 'effective_from',
                    'taxable_items', 'exempt_items', 'zero_rated_items', 'is_active',
                ])
            );

            return $config;
        });
    }
}
