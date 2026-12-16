<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use App\Models\ResortActivity;
use App\Models\SystemSetting;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StatutoryVatExemptionTest extends TestCase
{
    use RefreshDatabase;

    private function configureVat(string $method = TaxConfiguration::METHOD_INCLUSIVE, float $rate = 12.0): TaxConfiguration
    {
        return app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => $method,
            'vat_rate' => $rate,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);
    }

    private function makeUnit(float $price, int $maxOccupancy = 2): AccommodationUnit
    {
        static $n = 1;

        return AccommodationUnit::create([
            'unit_number' => 'VAT-ROOM-'.($n++),
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => $maxOccupancy,
            'max_adults' => $maxOccupancy,
            'max_children' => 0,
            'price_per_night' => $price,
            'price_per_hour' => round($price / 4, 2),
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    private function makeDiscount(string $name, float $value = 20.0, string $appliesTo = 'all', string $scope = Discount::SCOPE_PER_ID_SINGLE_UNIT, bool $requiresId = true): Discount
    {
        static $d = 1;

        return Discount::create([
            'name' => $name,
            'code' => 'D'.($d++).strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 4)),
            'type' => Discount::TYPE_PERCENT,
            'value' => $value,
            'applies_to' => $appliesTo,
            'discount_scope' => $scope,
            'requires_id' => $requiresId,
            'is_active' => true,
        ]);
    }

    public function test_vat_inclusive_senior_citizen_exemption_and_statutory_discount_with_historical_payment_and_rejection_restore(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 1);
        $senior = $this->makeDiscount('Senior Citizen', 20.0);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(10)->toDateString(),
            'check_out' => now()->addDays(11)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_claims' => [[
                'discount_id' => $senior->id,
                'holder_name' => 'Lola Maria',
                'id_number' => 'OSCA-1001',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1,
                'is_primary' => true,
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'age' => 68,
                'discount_id' => $senior->id,
            ]],
        ]);

        // Pending claim must NOT deduct VAT exemption or statutory discount yet
        $pendingSummary = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(224000, $pendingSummary['booking_total_centavos']);
        $this->assertSame(0, $pendingSummary['tax_exemption_centavos']);
        $this->assertSame(0, $pendingSummary['statutory_discount_centavos']);

        // Simulate an already-recorded historical verified payment (₱1,120.00) before discount approval
        $pay = $booking->payment->fresh();
        $pay->update([
            'status' => 'success',
            'metadata' => array_replace($pay->metadata ?? [], [
                'amount_collected' => 1120.00,
                'paid_amount' => 1120.00,
            ]),
        ]);
        $this->assertSame(1120.0, $booking->payment->fresh()->amountCollected());

        // Approve Senior Citizen claim:
        // VAT-exclusive = 2240 / 1.12 = 2000.00
        // VAT exemption = 2240 - 2000 = 240.00
        // Statutory discount = 2000 * 20% = 400.00
        // Final payable = 2000 - 400 = 1600.00
        $claim = $booking->discountClaims()->sole();
        $approved = app(BookingService::class)->verifyDiscountClaim($claim, BookingDiscountClaim::STATUS_APPROVED, 'Verified OSCA ID', $admin);

        $this->assertSame(400.00, (float) $claim->fresh()->computed_amount);
        $this->assertSame(400.00, (float) $approved->discount_amount);
        $this->assertSame(0.00, (float) $approved->taxable_amount);
        $this->assertSame(0.00, (float) $approved->tax_amount);
        $this->assertSame(1600.00, (float) $approved->total_amount);

        // Historical verified payment must be preserved unchanged
        $this->assertSame(1120.0, $approved->payment->fresh()->amountCollected());

        $fin = $approved->financialSummary()['financials'];
        $this->assertSame(224000, $fin['accommodation_subtotal_centavos']);
        $this->assertSame(24000, $fin['tax_exemption_centavos']);
        $this->assertSame(0, $fin['vat_waived_centavos']);
        $this->assertSame(40000, $fin['statutory_discount_centavos']);
        $this->assertSame(160000, $fin['vat_exempt_sales_centavos']);
        $this->assertSame(160000, $fin['booking_total_centavos']);
        $this->assertSame(112000, $fin['verified_payments_centavos']);
        $this->assertSame(48000, $fin['remaining_balance_centavos']);

        // Rejecting the claim afterward restores the original gross total & VAT with zero drift
        $reverted = app(BookingService::class)->verifyDiscountClaim($claim->fresh(), BookingDiscountClaim::STATUS_REJECTED, 'ID mismatch', $admin);
        $this->assertSame(2240.00, (float) $reverted->total_amount);
        $this->assertSame(2000.00, (float) $reverted->taxable_amount);
        $this->assertSame(240.00, (float) $reverted->tax_amount);
        $this->assertSame(0, $reverted->financialSummary()['financials']['tax_exemption_centavos']);
        $this->assertSame(0, $reverted->financialSummary()['financials']['statutory_discount_centavos']);
        $this->assertSame(1120.0, $reverted->payment->fresh()->amountCollected());
    }

    public function test_vat_inclusive_pwd_centavo_half_up_rounding_is_exact(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(1500.00, 1);
        $pwd = $this->makeDiscount('PWD Discount', 20.0);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(12)->toDateString(),
            'check_out' => now()->addDays(13)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $pwd->id,
                'holder_name' => 'Pedro Reyes',
                'id_number' => 'PWD-2026-01',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1,
                'is_primary' => true,
                'first_name' => 'Pedro',
                'last_name' => 'Reyes',
                'age' => 42,
                'discount_id' => $pwd->id,
            ]],
        ]);

        // 1500 / 1.12 = 1339.2857... -> 1339.29
        // VAT exemption = 1500.00 - 1339.29 = 160.71
        // 20% statutory discount = 1339.29 * 0.20 = 267.858 -> 267.86
        // Final payable = 1339.29 - 267.86 = 1071.43
        $approved = app(BookingService::class)->verifyDiscountClaim($booking->discountClaims()->sole(), BookingDiscountClaim::STATUS_APPROVED, 'Verified PWD ID', $admin);
        $fin = $approved->financialSummary()['financials'];

        $this->assertSame(150000, $fin['accommodation_subtotal_centavos']);
        $this->assertSame(16071, $fin['tax_exemption_centavos']);
        $this->assertSame(26786, $fin['statutory_discount_centavos']);
        $this->assertSame(107143, $fin['booking_total_centavos']);
        $this->assertSame(150000, $fin['booking_total_centavos'] + $fin['tax_exemption_centavos'] + $fin['statutory_discount_centavos']);
    }

    public function test_vat_inclusive_shared_room_applies_exemption_only_to_verified_qualifying_charge_and_never_multiplies_by_guests(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 2);
        $senior = $this->makeDiscount('Senior Citizen', 20.0, 'all', Discount::SCOPE_PER_ELIGIBLE_GUEST_SHARE);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(14)->toDateString(),
            'check_out' => now()->addDays(15)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'cash',
            'discount_claims' => [
                [
                    'discount_id' => $senior->id,
                    'holder_name' => 'Lola Maria',
                    'id_number' => 'OSCA-2001',
                    'guest_index' => 1,
                ],
                [
                    'discount_id' => $senior->id,
                    'holder_name' => 'Lolo Jose',
                    'id_number' => 'OSCA-2002',
                    'guest_index' => 2,
                ],
            ],
            'guest_manifest' => [
                [
                    'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Maria', 'last_name' => 'Santos', 'age' => 68, 'discount_id' => $senior->id,
                ],
                [
                    'guest_index' => 2, 'is_primary' => false, 'first_name' => 'Jose', 'last_name' => 'Santos', 'age' => 70, 'discount_id' => $senior->id,
                ],
            ],
        ]);

        // Approve both claims with ₱1,120.00 qualifying share each:
        // System must NOT multiply or stack on the same qualifying bucket — single winning benefit applies once.
        $claims = $booking->discountClaims()->orderBy('id')->get();
        app(BookingService::class)->verifyDiscountClaim($claims[0], BookingDiscountClaim::STATUS_APPROVED, '1 of 2 guests share', $admin, 112000);
        $approved = app(BookingService::class)->verifyDiscountClaim($claims[1], BookingDiscountClaim::STATUS_APPROVED, '1 of 2 guests share', $admin, 112000);

        // Qualifying ₱1,120.00 -> VAT-excl ₱1,000.00, VAT exemption ₱120.00, 20% discount ₱200.00, VAT-exempt sales ₱800.00
        // Non-exempt half ₱1,120.00 -> VATable sales ₱1,000.00, 12% VAT ₱120.00
        // Final payable = ₱800.00 + ₱1,120.00 = ₱1,920.00
        $fin = $approved->financialSummary()['financials'];
        $this->assertSame(12000, $fin['tax_exemption_centavos']);
        $this->assertSame(20000, $fin['statutory_discount_centavos']);
        $this->assertSame(80000, $fin['vat_exempt_sales_centavos']);
        $this->assertSame(192000, $fin['booking_total_centavos']);
        $this->assertSame(1000.00, (float) $approved->taxable_amount);
        $this->assertSame(120.00, (float) $approved->tax_amount);
        $this->assertSame(1920.00, (float) $approved->total_amount);

        // Second claim on the same bucket must NOT receive a stacked discount
        $this->assertSame(200.00, (float) $claims[0]->fresh()->computed_amount);
        $this->assertSame(0.00, (float) $claims[1]->fresh()->computed_amount);
    }

    public function test_vat_exclusive_pricing_avoids_duplicate_vat_deduction_and_matches_vat_inclusive_payable(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_EXCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $senior = $this->makeDiscount('Senior Citizen', 20.0);

        // Case 1: Single guest on ₱2,000.00 VAT-exclusive (+12% VAT = ₱2,240.00 initially)
        $unitSingle = $this->makeUnit(2000.00, 1);
        $single = app(BookingService::class)->createRegular([
            'unit' => $unitSingle,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(16)->toDateString(),
            'check_out' => now()->addDays(17)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $senior->id,
                'holder_name' => 'Lola Rosa',
                'id_number' => 'OSCA-3001',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Rosa', 'last_name' => 'Cruz', 'age' => 65, 'discount_id' => $senior->id,
            ]],
        ]);
        $this->assertSame(2240.00, (float) $single->total_amount);

        $approvedSingle = app(BookingService::class)->verifyDiscountClaim($single->discountClaims()->sole(), BookingDiscountClaim::STATUS_APPROVED, 'Verified OSCA', $admin);
        $finSingle = $approvedSingle->financialSummary()['financials'];

        // Must NOT divide 2000 by 1.12 again! Final payable must be ₱1,600.00 (same as VAT-inclusive ₱2,240).
        $this->assertSame(200000, $finSingle['accommodation_subtotal_centavos']);
        $this->assertSame(0, $finSingle['tax_exemption_centavos']); // not double-deducted from VAT-excl subtotal
        $this->assertSame(24000, $finSingle['vat_waived_centavos']); // ₱240 VAT waived
        $this->assertSame(40000, $finSingle['statutory_discount_centavos']); // 20% of ₱2,000
        $this->assertSame(0, $finSingle['tax_added_centavos']);
        $this->assertSame(160000, $finSingle['vat_exempt_sales_centavos']);
        $this->assertSame(160000, $finSingle['booking_total_centavos']);
        $this->assertSame(0.00, (float) $approvedSingle->taxable_amount);
        $this->assertSame(0.00, (float) $approvedSingle->tax_amount);

        // Case 2: Shared 2-guest room (₱2,000 VAT-exclusive, ₱1,000 qualifying for 1 Senior)
        $unitShared = $this->makeUnit(2000.00, 2);
        $shared = app(BookingService::class)->createRegular([
            'unit' => $unitShared,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(18)->toDateString(),
            'check_out' => now()->addDays(19)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $senior->id,
                'holder_name' => 'Lola Rosa',
                'id_number' => 'OSCA-3002',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [
                ['guest_index' => 1, 'is_primary' => true, 'first_name' => 'Rosa', 'last_name' => 'Cruz', 'age' => 65, 'discount_id' => $senior->id],
                ['guest_index' => 2, 'is_primary' => false, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'age' => 30],
            ],
        ]);
        $approvedShared = app(BookingService::class)->verifyDiscountClaim($shared->discountClaims()->sole(), BookingDiscountClaim::STATUS_APPROVED, 'Half share of VAT-excl room', $admin, 100000);
        $finShared = $approvedShared->financialSummary()['financials'];

        // Qualifying ₱1,000 -> -₱200 discount, ₱0 VAT added (₱120 VAT waived) -> ₱800 VAT-exempt sales
        // Regular ₱1,000 -> +₱120 VAT -> ₱1,120
        // Final payable = ₱1,920.00 (exact match with VAT-inclusive!)
        $this->assertSame(0, $finShared['tax_exemption_centavos']);
        $this->assertSame(12000, $finShared['vat_waived_centavos']);
        $this->assertSame(20000, $finShared['statutory_discount_centavos']);
        $this->assertSame(12000, $finShared['tax_added_centavos']);
        $this->assertSame(80000, $finShared['vat_exempt_sales_centavos']);
        $this->assertSame(192000, $finShared['booking_total_centavos']);
    }

    public function test_non_statutory_student_discount_does_not_receive_vat_exemption(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 1);
        $student = $this->makeDiscount('Student Discount', 10.0);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(20)->toDateString(),
            'check_out' => now()->addDays(21)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $student->id,
                'holder_name' => 'Juan Cruz',
                'id_number' => 'STU-101',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Juan', 'last_name' => 'Cruz', 'age' => 20, 'discount_id' => $student->id,
            ]],
        ]);

        $approved = app(BookingService::class)->verifyDiscountClaim($booking->discountClaims()->sole(), BookingDiscountClaim::STATUS_APPROVED, 'Verified Student ID', $admin);
        $fin = $approved->financialSummary()['financials'];

        $this->assertSame(0, $fin['tax_exemption_centavos']);
        $this->assertSame(0, $fin['vat_waived_centavos']);
        $this->assertSame(22400, $fin['statutory_discount_centavos']);
        $this->assertSame(201600, $fin['booking_total_centavos']);
        $this->assertSame(1800.00, (float) $approved->taxable_amount);
        $this->assertSame(216.00, (float) $approved->tax_amount);
    }

    public function test_vat_exemption_and_statutory_discount_display_separately_across_previews_admin_cancellation_and_receipts(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        SystemSetting::set('reschedule_fee_percent', '10');
        SystemSetting::set('cancellation_fee_percent', '10');

        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 1);
        $senior = $this->makeDiscount('Senior Citizen', 20.0, 'room');
        $activity = ResortActivity::create([
            'title' => 'Kayak Rental',
            'price' => 560.00,
            'is_active' => true,
            'is_bookable' => true,
        ]);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(25)->toDateString(),
            'check_out' => now()->addDays(26)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_claims' => [[
                'discount_id' => $senior->id,
                'holder_name' => 'Lola Elena',
                'id_number' => 'OSCA-4001',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Elena', 'last_name' => 'Diaz', 'age' => 72, 'discount_id' => $senior->id,
            ]],
        ]);
        $booking = app(BookingService::class)->verifyDiscountClaim($booking->discountClaims()->sole(), BookingDiscountClaim::STATUS_APPROVED, 'Verified OSCA', $admin);
        app(BookingService::class)->approvePayment($booking->payment->fresh());
        $booking = $booking->fresh(['payment', 'discountClaims', 'activities']);

        // 1. Booking Summary API
        Sanctum::actingAs($tourist);
        $this->getJson("/api/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('financials.tax_exemption_centavos', 24000)
            ->assertJsonPath('financials.statutory_discount_centavos', 40000)
            ->assertJsonPath('financials.booking_total_centavos', 160000);

        // 2. Reschedule preview (same unit & duration -> preserves VAT exemption & statutory discount; 10% reschedule fee on net ₱1,600 = ₱160)
        $rescheduleQuote = $this->postJson("/api/bookings/{$booking->id}/modify/preview", [
            'new_accommodation_unit_id' => $unit->id,
            'reschedule_check_in' => now()->addDays(28)->toDateString(),
            'reschedule_check_out' => now()->addDays(29)->toDateString(),
        ])->assertOk();
        $rescheduleQuote
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 24000)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 40000)
            ->assertJsonPath('proposed.financials.reschedule_fee_centavos', 16000)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 176000);

        // 3. Modification preview adding an activity (₱560 VAT-inclusive) while keeping the verified Senior room stay unchanged
        // Room remains ₱1,600 (₱240 VAT exemption + ₱400 statutory discount); added Kayak is ₱560 (₱500 VATable + ₱60 VAT) -> Total ₱2,160
        $addActivityQuote = $this->postJson("/api/bookings/{$booking->id}/modify/preview", [
            'new_accommodation_unit_id' => $unit->id,
            'activity_ids' => [$activity->id],
        ])->assertOk();
        $addActivityQuote
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 24000)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 40000)
            ->assertJsonPath('proposed.financials.additional_charges_centavos', 56000)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 216000);

        // 4. Admin financial breakdown (/payments/{id}) shows VAT Exemption and Approved Statutory Discount separately
        $this->actingAs($admin, 'web')
            ->get(route('payments.show', $booking->payment))
            ->assertOk()
            ->assertSee('VAT Exemption')
            ->assertSee('-₱240.00')
            ->assertSee('Approved Statutory Discount')
            ->assertSee('-₱400.00')
            ->assertSee('VAT-Exempt Sales')
            ->assertSee('₱1,600.00');

        // 5. Printable receipt (/tourist/bookings/{id}/receipt) & PDF receipt
        $this->actingAs($tourist, 'web')
            ->get(route('tourist.bookings.receipt', $booking))
            ->assertOk()
            ->assertSee('VAT Exemption')
            ->assertSee('−₱240.00')
            ->assertSee('Approved Statutory Discount')
            ->assertSee('−₱400.00')
            ->assertSee('VAT-Exempt Sales');

        Sanctum::actingAs($tourist);
        $this->getJson("/api/bookings/{$booking->id}/receipt")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // 6. Cancellation preview & settlement: 10% cancellation fee on net post-exemption accommodation (₱1,600 -> ₱160.00), NOT pre-exemption ₱2,240!
        $cancelPreview = app(BookingService::class)->previewCancellation($booking->fresh());
        $this->assertSame(24000, $cancelPreview['tax_exemption_centavos']);
        $this->assertSame(40000, $cancelPreview['statutory_discount_centavos']);
        $this->assertSame(160.00, $cancelPreview['cancellation_fee']);

        app(BookingService::class)->cancel($booking->fresh(), 'Change of travel plans');
        $cancelledFin = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(24000, $cancelledFin['tax_exemption_centavos']);
        $this->assertSame(40000, $cancelledFin['statutory_discount_centavos']);
        $this->assertSame(16000, $cancelledFin['cancellation_settlement_centavos']);
    }
}
