<?php

namespace App\Http\Controllers;

use App\Models\TaxConfiguration;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Http\Request;

class WebTaxSettingsController extends Controller
{
    public function update(Request $request, TaxConfigurationService $taxes)
    {
        $data = $request->validate([
            'tax_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'registration_type' => ['required', 'in:vat,non_vat,other'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pricing_method' => ['required', 'in:inclusive,exclusive'],
            'effective_from' => ['nullable', 'date'],
            'business_name' => ['nullable', 'string', 'max:180'],
            'business_address' => ['nullable', 'string', 'max:255'],
            'tin' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'taxable_items' => ['nullable', 'array'],
            'exempt_items' => ['nullable', 'array'],
            'zero_rated_items' => ['nullable', 'array'],
        ], [
            'registration_type.in' => 'Choose VAT registered, Non-VAT, or Other.',
            'pricing_method.in' => 'Choose whether advertised prices include or exclude VAT.',
        ]);

        if ($data['registration_type'] !== TaxConfiguration::TYPE_VAT) {
            // Non-VAT / other: keep rate for reference but guests are not charged VAT.
            $data['pricing_method'] = TaxConfiguration::METHOD_INCLUSIVE;
        }

        $taxes->save($data);

        if ($request->input('return_to') === 'maintenance') {
            return redirect()
                ->route('maintenance.section', 'vat')
                ->with('success', 'VAT & tax settings saved. New bookings and client receipts use these rules; past bookings keep their original breakdown.');
        }

        return redirect()
            ->route('settings.index', ['tab' => 'tax'])
            ->with('success', 'Tax and pricing settings were saved. New bookings use these rules; past bookings keep their original breakdown.');
    }
}
