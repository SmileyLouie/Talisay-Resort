<?php

namespace Tests\Feature;

use App\Exceptions\BookingConflictException;
use App\Models\AccommodationUnit;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlexibleDownpaymentTest extends TestCase
{
    use RefreshDatabase;

    private function seedUnitAndUsers(): array
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            ['name' => 'GCash', 'icon' => 'bi-wallet2', 'is_active' => true, 'sort_order' => 1]
        );

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM FD1',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_adults' => 4,
            'max_children' => 2,
            'max_occupancy' => 6,
            'price_per_night' => 1000,
            'price_per_hour' => 200,
            'is_available' => true,
        ]);

        return [$admin, $guest, $unit];
    }

    public function test_custom_downpayment_below_50_percent_minimum_is_rejected(): void
    {
        [, $guest, $unit] = $this->seedUnitAndUsers();

        $this->expectException(BookingConflictException::class);
        $this->expectExceptionMessage('50% minimum');

        app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => now('Asia/Manila')->addDays(5)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(6)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'custom_downpayment_amount' => 400, // under 50% of ₱1,000 (₱500)
        ]);
    }

    public function test_custom_downpayment_above_minimum_records_exact_amount_and_balance_on_receipt(): void
    {
        [, $guest, $unit] = $this->seedUnitAndUsers();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => now('Asia/Manila')->addDays(8)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(9)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'custom_downpayment_amount' => 600, // 60% of ₱1,000
        ]);

        $payment = $booking->payment()->firstOrFail();

        $this->assertSame('down', $payment->metadata['payment_plan'] ?? null);
        $this->assertTrue((bool) ($payment->metadata['custom_downpayment'] ?? false));
        $this->assertSame(60, (int) ($payment->metadata['down_payment_percent'] ?? 0));
        $this->assertEquals(600.0, (float) $payment->amount);
        $this->assertEquals(400.0, (float) ($payment->metadata['balance'] ?? 0));

        $payment->update(['status' => 'success']);

        $this->actingAs($guest)
            ->get(route('tourist.bookings.receipt', $booking))
            ->assertOk()
            ->assertSee('Custom Down Payment (60%)')
            ->assertSee('600.00')
            ->assertSee('400.00');
    }

    public function test_custom_downpayment_equal_to_full_total_switches_to_full_payment(): void
    {
        [, $guest, $unit] = $this->seedUnitAndUsers();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => now('Asia/Manila')->addDays(12)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(13)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'custom_downpayment_amount' => 1000,
        ]);

        $payment = $booking->payment()->firstOrFail();

        $this->assertSame('full', $payment->metadata['payment_plan'] ?? null);
        $this->assertEquals(1000.0, (float) $payment->amount);
        $this->assertEquals(0.0, (float) ($payment->metadata['balance'] ?? 0));
    }

    public function test_custom_downpayment_with_pending_senior_id_deducts_discount_from_remaining_balance(): void
    {
        [$admin, $guest, $unit] = $this->seedUnitAndUsers();

        $senior = Discount::create([
            'name' => 'Senior Citizen',
            'type' => 'percent',
            'value' => 20,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => now('Asia/Manila')->addDays(16)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(17)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'custom_downpayment_amount' => 600,
            'discount_id' => $senior->id,
            'discount_holder_name' => 'Lola Carmen',
            'discount_id_number' => 'OSCA-FD1',
            'discount_proof_path' => 'discount-proofs/lola-fd1.jpg',
            'discount_verification_status' => 'pending',
        ]);

        $payment = $booking->payment()->firstOrFail();
        $this->assertEquals(600.0, (float) $payment->amount);
        $this->assertEquals(400.0, (float) ($payment->metadata['balance'] ?? 0));

        $payment->update(['status' => 'success']);

        // Admin approves Senior ID (20% of ₱1,000 = ₱200 off -> total ₱800, balance ₱200, ₱0 refund)
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), ['decision' => 'approved'])
            ->assertRedirect();

        $booking->refresh();
        $payment->refresh();

        $this->assertEquals(200.0, (float) $booking->discount_amount);
        $this->assertEquals(800.0, (float) $booking->total_amount);
        $this->assertEquals(200.0, (float) ($payment->metadata['balance'] ?? 0));
    }

    public function test_public_booking_page_renders_custom_downpayment_input_and_quick_chips(): void
    {
        $this->get(route('public.booking'))
            ->assertOk()
            ->assertSee('name="custom_downpayment_amount"', false)
            ->assertSee('Custom Amount to Pay Now')
            ->assertSee('data-dp-chip="min"', false)
            ->assertSee('data-dp-chip="mid"', false)
            ->assertSee('data-dp-chip="full"', false);
    }

    public function test_admin_can_configure_downpayment_percentage_mode_and_category_overrides(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('maintenance.downpayment.save'), [
                'down_payment_required'          => '1',
                'down_payment_percent'           => 40,
                'down_payment_allow_custom'      => '1',
                'down_payment_percent_room'      => 50,
                'down_payment_percent_cottage'   => 30,
                'down_payment_percent_exclusive' => 70,
                'down_payment_policy_title'      => 'Downpayment Policy',
                'down_payment_policy_notice'     => 'Minimum {percent}% downpayment required.',
                'down_payment_balance_rule'      => 'Pay remaining balance at front desk.',
                'down_payment_policy_rules'      => "Minimum {percent}% required.",
            ])
            ->assertRedirect(route('maintenance.section', 'downpayment'));

        $this->assertSame(40, \App\Support\BookingRules::downPaymentPercent());
        $this->assertSame(50, \App\Support\BookingRules::downPaymentPercentFor('room'));
        $this->assertSame(30, \App\Support\BookingRules::downPaymentPercentFor('cottage'));
        $this->assertSame(70, \App\Support\BookingRules::downPaymentPercentFor('exclusive'));
        $this->assertTrue(\App\Support\BookingRules::downPaymentAllowCustom());

        // Verify PriceBreakdownService applies the category override (30% for cottage -> ₱300 of ₱1,000)
        $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate(
            [['key' => 'cottage', 'category' => 'accommodation', 'description' => 'Cottage 1', 'quantity' => 1, 'unit_price' => 1000, 'tax_class' => 'standard']],
            null,
            ['payment_method' => 'gcash', 'payment_plan' => 'down', 'booking_category' => 'cottage']
        );
        $this->assertEquals(300.0, (float) $breakdown->payment['amount_due']);
        $this->assertEquals(700.0, (float) $breakdown->payment['remaining_balance']);
        $this->assertSame(30, $breakdown->payment['down_payment_percent']);

        // Verify Maintenance & Utilities pages render 200 OK
        $this->actingAs($admin)->get(route('maintenance.section', 'downpayment'))->assertOk();
        $this->actingAs($admin)->get(route('utilities.index', ['tab' => 'downpayment']))->assertOk();
    }

    public function test_disabling_flexible_custom_downpayment_locks_to_exact_fixed_percentage(): void
    {
        \App\Models\SystemSetting::set('down_payment_required', '1');
        \App\Models\SystemSetting::set('down_payment_percent', '50');
        \App\Models\SystemSetting::set('down_payment_allow_custom', '0');

        $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate(
            [['key' => 'room', 'category' => 'accommodation', 'description' => 'Room 1', 'quantity' => 1, 'unit_price' => 1000, 'tax_class' => 'standard']],
            null,
            ['payment_method' => 'gcash', 'payment_plan' => 'down', 'booking_category' => 'room', 'custom_downpayment_amount' => 750]
        );

        $this->assertEquals(500.0, (float) $breakdown->payment['amount_due']);
        $this->assertEquals(500.0, (float) $breakdown->payment['remaining_balance']);
        $this->assertFalse($breakdown->payment['custom_downpayment']);
    }
}
