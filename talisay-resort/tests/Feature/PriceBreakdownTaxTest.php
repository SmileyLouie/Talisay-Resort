<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Pricing\PriceBreakdownService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceBreakdownTaxTest extends TestCase
{
    use RefreshDatabase;

    private function unit(): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => 'COTTAGE TAX',
            'unit_type' => 'cottage',
            'variant' => 'normal',
            'price_per_night' => 1000,
            'price_per_hour' => 100,
            'is_available' => true,
            'max_occupancy' => 6,
            'max_adults' => 6,
            'max_children' => 0,
        ]);
    }

    private function setTax(string $type, string $method = 'inclusive', float $rate = 12): TaxConfiguration
    {
        return app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT',
            'registration_type' => $type,
            'pricing_method' => $method,
            'vat_rate' => $rate,
            'business_name' => 'Talisay Beach Resort',
            'effective_from' => now()->toDateString(),
        ]);
    }

    public function test_non_vat_does_not_charge_guest_vat(): void
    {
        $this->setTax(TaxConfiguration::TYPE_NON_VAT);
        $breakdown = app(PriceBreakdownService::class)->calculate([[
            'category' => 'accommodation',
            'description' => 'Cottage',
            'quantity' => 2,
            'unit_price' => 1000,
        ]]);

        $this->assertSame(2000.0, $breakdown->grandTotal);
        $this->assertSame(0.0, $breakdown->taxAmount);
        $this->assertFalse($breakdown->tax['charges_guest_vat']);
    }

    public function test_vat_exclusive_adds_twelve_percent(): void
    {
        $this->setTax(TaxConfiguration::TYPE_VAT, TaxConfiguration::METHOD_EXCLUSIVE, 12);
        $breakdown = app(PriceBreakdownService::class)->calculate([[
            'category' => 'accommodation',
            'description' => 'Cottage',
            'quantity' => 1,
            'unit_price' => 1000,
        ]]);

        $this->assertSame(1000.0, $breakdown->taxable);
        $this->assertSame(120.0, $breakdown->taxAmount);
        $this->assertSame(1120.0, $breakdown->grandTotal);
    }

    public function test_vat_inclusive_extracts_without_adding_again(): void
    {
        $this->setTax(TaxConfiguration::TYPE_VAT, TaxConfiguration::METHOD_INCLUSIVE, 12);
        $breakdown = app(PriceBreakdownService::class)->calculate([[
            'category' => 'accommodation',
            'description' => 'Cottage',
            'quantity' => 1,
            'unit_price' => 1120,
        ]]);

        $this->assertSame(1120.0, $breakdown->grandTotal);
        $this->assertSame(1000.0, $breakdown->taxable);
        $this->assertSame(120.0, $breakdown->taxAmount);
    }

    public function test_discount_reduces_taxable_base_before_exclusive_vat(): void
    {
        $this->setTax(TaxConfiguration::TYPE_VAT, TaxConfiguration::METHOD_EXCLUSIVE, 12);
        $breakdown = app(PriceBreakdownService::class)->calculate(
            [['category' => 'accommodation', 'description' => 'Cottage', 'quantity' => 1, 'unit_price' => 1000]],
            ['amount' => 100]
        );

        $this->assertSame(1000.0, $breakdown->subtotal);
        $this->assertSame(100.0, $breakdown->discount);
        $this->assertSame(900.0, $breakdown->taxable);
        $this->assertSame(108.0, $breakdown->taxAmount);
        $this->assertSame(1008.0, $breakdown->grandTotal);
    }

    public function test_booking_create_freezes_tax_snapshot_for_history(): void
    {
        $this->setTax(TaxConfiguration::TYPE_VAT, TaxConfiguration::METHOD_EXCLUSIVE, 12);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $unit = $this->unit();

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(5)->toDateString(),
            'guests_count' => 2,
            'user_id' => $admin->id,
            'payment_method' => 'cash',
            'booking_source' => 'manual',
            'status' => Booking::STATUS_PENDING,
            'created_by' => $admin->id,
        ]);

        $this->assertSame(2240.0, (float) $booking->total_amount); // 2 nights * 1000 + 12%
        $this->assertSame('vat', $booking->tax_registration_type);
        $this->assertSame('exclusive', $booking->tax_pricing_method);
        $this->assertNotEmpty($booking->price_breakdown);
        $this->assertGreaterThan(0, $booking->priceBreakdownLines()->count());

        // Changing future tax settings must not rewrite historical booking totals.
        $this->setTax(TaxConfiguration::TYPE_NON_VAT);
        $booking->refresh();
        $this->assertSame(2240.0, (float) $booking->total_amount);
        $this->assertSame(240.0, (float) $booking->tax_amount);
    }

    public function test_partial_payment_amounts_come_from_breakdown(): void
    {
        $this->setTax(TaxConfiguration::TYPE_NON_VAT);
        \App\Models\SystemSetting::set('down_payment_percent', '50');

        $breakdown = app(PriceBreakdownService::class)->calculate(
            [['category' => 'accommodation', 'description' => 'Cottage', 'quantity' => 2, 'unit_price' => 1000]],
            null,
            ['payment_method' => 'gcash', 'payment_plan' => 'down']
        );

        $this->assertSame(2000.0, $breakdown->grandTotal);
        $this->assertSame('down', $breakdown->payment['payment_plan']);
        $this->assertSame(1000.0, (float) $breakdown->payment['amount_due']);
        $this->assertSame(1000.0, (float) $breakdown->payment['remaining_balance']);
    }

    public function test_mobile_availability_returns_price_breakdown(): void
    {
        $this->setTax(TaxConfiguration::TYPE_NON_VAT);
        $unit = $this->unit();

        $response = $this->getJson('/api/mobile/units/'.$unit->id.'/availability?check_in='
            .now()->addDays(4)->toDateString()
            .'&check_out='.now()->addDays(6)->toDateString());

        $response->assertOk()
            ->assertJsonPath('total_amount', 2000)
            ->assertJsonStructure(['price_breakdown' => ['lines', 'grand_total', 'tax_note'], 'tax_note']);
    }

    public function test_admin_can_save_tax_settings_with_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $this->put(route('settings.tax.save'), [
            'tax_name' => 'VAT',
            'registration_type' => 'vat',
            'vat_rate' => 12,
            'pricing_method' => 'inclusive',
            'business_name' => 'Talisay Beach Resort',
            'tin' => '123-456-789',
            'effective_from' => now()->toDateString(),
        ])->assertRedirect(route('settings.index', ['tab' => 'tax']));

        $this->assertDatabaseHas('tax_configurations', [
            'registration_type' => 'vat',
            'pricing_method' => 'inclusive',
            'is_active' => 1,
            'tin' => '123-456-789',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tax_configuration_updated']);
    }
}
