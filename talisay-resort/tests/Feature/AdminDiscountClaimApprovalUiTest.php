<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\Discount;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDiscountClaimApprovalUiTest extends TestCase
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
            'unit_number' => 'ADM-CLAIM-'.($n++),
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

    private function makeDiscount(string $name, float $value = 20.0, string $type = Discount::TYPE_PERCENT, string $scope = Discount::SCOPE_PER_ID_SINGLE_UNIT, bool $requiresId = true): Discount
    {
        static $d = 1;

        return Discount::create([
            'name' => $name,
            'code' => 'AC'.($d++).strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 4)),
            'type' => $type,
            'value' => $value,
            'applies_to' => 'all',
            'discount_scope' => $scope,
            'requires_id' => $requiresId,
            'is_active' => true,
        ]);
    }

    public function test_single_occupancy_preview_and_automatic_approval_with_partial_payment_and_overpayment(): void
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
                'holder_name' => 'Lola Rosa',
                'id_number' => 'OSCA-9001',
                'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Rosa', 'last_name' => 'Santos', 'age' => 67, 'discount_id' => $senior->id,
            ]],
        ]);
        $claim = $booking->discountClaims()->sole();

        // Simulate existing verified partial payment (₱1,120.00)
        $payment = $booking->payment->fresh();
        $payment->update([
            'status' => 'success',
            'metadata' => array_replace($payment->metadata ?? [], [
                'amount_collected' => 1120.00,
                'paid_amount' => 1120.00,
            ]),
        ]);

        // Authoritative backend preview for single-occupancy (no qualifying_amount_centavos needed)
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claim]))
            ->assertOk()
            ->assertJsonPath('preview.is_mixed_occupancy', false)
            ->assertJsonPath('preview.needs_qualifying_amount', false)
            ->assertJsonPath('preview.accommodation_price_centavos', 224000)
            ->assertJsonPath('preview.vat_exemption_centavos', 24000)
            ->assertJsonPath('preview.statutory_discount_centavos', 40000)
            ->assertJsonPath('preview.total_savings_centavos', 64000)
            ->assertJsonPath('preview.updated_booking_total_centavos', 160000)
            ->assertJsonPath('preview.total_paid_centavos', 112000)
            ->assertJsonPath('preview.remaining_balance_centavos', 48000)
            ->assertJsonPath('preview.overpayment_centavos', 0);

        // /bookings renders the claim with preloaded preview and single-occupancy flag
        $bookingsHtml = $this->actingAs($admin)->get('/bookings')->assertOk()->getContent();
        $this->assertStringContainsString('Lola Rosa', $bookingsHtml);
        $this->assertStringContainsString('vat_exemption_centavos', $bookingsHtml);

        // Now test Overpayment scenario: guest already paid full ₱2,240.00
        $payment->update([
            'amount' => 2240.00,
            'metadata' => array_replace($payment->metadata ?? [], [
                'amount_collected' => 2240.00,
                'paid_amount' => 2240.00,
            ]),
        ]);
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claim]))
            ->assertOk()
            ->assertJsonPath('preview.total_paid_centavos', 224000)
            ->assertJsonPath('preview.remaining_balance_centavos', 0)
            ->assertJsonPath('preview.overpayment_centavos', 64000);

        // Approve automatically on full qualifying charge (even if a client tried passing a custom amount, single-occupancy ignores it)
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claim]), [
                'decision' => 'approved',
                'qualifying_amount_centavos' => 50000,
            ])
            ->assertOk()
            ->assertJsonPath('financials.tax_exemption_centavos', 24000)
            ->assertJsonPath('financials.statutory_discount_centavos', 40000)
            ->assertJsonPath('financials.booking_total_centavos', 160000)
            ->assertJsonPath('financials.verified_payments_centavos', 224000)
            ->assertJsonPath('financials.overpayment_centavos', 64000);

        // Historical payment record preserved untouched
        $this->assertSame(2240.0, $payment->fresh()->amountCollected());
    }

    public function test_mixed_occupancy_and_multiple_eligible_guests_prevent_duplicate_discounts_and_vat_exemptions(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 2);
        $senior = $this->makeDiscount('Senior Citizen', 20.0, Discount::TYPE_PERCENT, Discount::SCOPE_PER_ELIGIBLE_GUEST_SHARE);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(14)->toDateString(),
            'check_out' => now()->addDays(15)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'cash',
            'discount_claims' => [
                ['discount_id' => $senior->id, 'holder_name' => 'Lola Maria', 'id_number' => 'OSCA-501', 'guest_index' => 1],
                ['discount_id' => $senior->id, 'holder_name' => 'Lolo Jose', 'id_number' => 'OSCA-502', 'guest_index' => 2],
            ],
            'guest_manifest' => [
                ['guest_index' => 1, 'is_primary' => true, 'first_name' => 'Maria', 'last_name' => 'Cruz', 'age' => 68, 'discount_id' => $senior->id],
                ['guest_index' => 2, 'is_primary' => false, 'first_name' => 'Jose', 'last_name' => 'Cruz', 'age' => 70, 'discount_id' => $senior->id],
            ],
        ]);
        $claims = $booking->discountClaims()->orderBy('id')->get();

        // Without eligible charge: asks for qualifying amount
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claims[0]]))
            ->assertOk()
            ->assertJsonPath('preview.is_mixed_occupancy', true)
            ->assertJsonPath('preview.needs_qualifying_amount', true);

        // Exceeding accommodation charge is rejected immediately
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claims[0]]).'?qualifying_amount_centavos=300000')
            ->assertUnprocessable();

        // Valid mixed-occupancy eligible charge (₱1,120.00 = 112000 centavos)
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claims[0]]).'?qualifying_amount_centavos=112000')
            ->assertOk()
            ->assertJsonPath('preview.vat_exemption_centavos', 12000)
            ->assertJsonPath('preview.statutory_discount_centavos', 20000)
            ->assertJsonPath('preview.total_savings_centavos', 32000)
            ->assertJsonPath('preview.updated_booking_total_centavos', 192000);

        // Approving Claim #1 applies ₱120 VAT exemption + ₱200 statutory discount
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claims[0]]), [
                'decision' => 'approved',
                'qualifying_amount_centavos' => 112000,
                'note' => '1 of 2 guests pro-rata share',
            ])
            ->assertOk()
            ->assertJsonPath('financials.tax_exemption_centavos', 12000)
            ->assertJsonPath('financials.statutory_discount_centavos', 20000)
            ->assertJsonPath('financials.booking_total_centavos', 192000);

        // Previewing Claim #2 on the same shared ROOM qualifying charge shows no duplicate discount or VAT exemption
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$booking, $claims[1]]).'?qualifying_amount_centavos=112000')
            ->assertOk()
            ->assertJsonPath('preview.already_covered_by_approved_claim', true)
            ->assertJsonPath('preview.additional_savings_centavos', 0)
            ->assertJsonPath('preview.vat_exemption_centavos', 12000)
            ->assertJsonPath('preview.statutory_discount_centavos', 20000)
            ->assertJsonPath('preview.updated_booking_total_centavos', 192000);
    }

    public function test_existing_promotions_and_vat_exclusive_preview_never_stack_or_double_deduct(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $senior = $this->makeDiscount('Senior Citizen', 20.0);

        // 1. VAT-inclusive with lower existing commercial promo (₱200) -> Senior (₱640 total savings) replaces promo cleanly
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $unitA = $this->makeUnit(2240.00, 1);
        $bookingLowerPromo = app(BookingService::class)->createRegular([
            'unit' => $unitA,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(16)->toDateString(),
            'check_out' => now()->addDays(17)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $senior->id, 'holder_name' => 'Lola Elena', 'id_number' => 'OSCA-701', 'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Elena', 'last_name' => 'Diaz', 'age' => 69, 'discount_id' => $senior->id,
            ]],
        ]);
        // Attach an existing ₱200 commercial promotion onto the booking
        $bookingLowerPromo->update([
            'discount_amount' => 200.00,
            'total_amount' => 2040.00,
            'policy_snapshot' => array_replace($bookingLowerPromo->policy_snapshot ?? [], [
                'commercial_discount_centavos' => 20000,
            ]),
        ]);
        $claimA = $bookingLowerPromo->discountClaims()->sole();

        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$bookingLowerPromo, $claimA]))
            ->assertOk()
            ->assertJsonPath('preview.replaces_existing_promotion', true)
            ->assertJsonPath('preview.promotion_discount_centavos', 0)
            ->assertJsonPath('preview.vat_exemption_centavos', 24000)
            ->assertJsonPath('preview.statutory_discount_centavos', 40000)
            ->assertJsonPath('preview.total_savings_centavos', 64000)
            ->assertJsonPath('preview.updated_booking_total_centavos', 160000);

        // 2. Existing higher commercial promo (₱800) > Senior (₱640) -> Promo stays applied, no stacking
        $bookingLowerPromo->update([
            'discount_amount' => 800.00,
            'total_amount' => 1440.00,
            'policy_snapshot' => array_replace($bookingLowerPromo->policy_snapshot ?? [], [
                'commercial_discount_centavos' => 80000,
            ]),
        ]);
        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$bookingLowerPromo, $claimA]))
            ->assertOk()
            ->assertJsonPath('preview.existing_promotion_is_higher', true)
            ->assertJsonPath('preview.promotion_discount_centavos', 80000)
            ->assertJsonPath('preview.vat_exemption_centavos', 0)
            ->assertJsonPath('preview.statutory_discount_centavos', 0)
            ->assertJsonPath('preview.updated_booking_total_centavos', 144000);

        // 3. VAT-exclusive pricing (₱2,000 + 12% VAT) -> preview shows ₱240 VAT waived + ₱400 statutory discount = ₱1,600
        $this->configureVat(TaxConfiguration::METHOD_EXCLUSIVE, 12.0);
        $unitB = $this->makeUnit(2000.00, 1);
        $bookingExcl = app(BookingService::class)->createRegular([
            'unit' => $unitB,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(20)->toDateString(),
            'check_out' => now()->addDays(21)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $senior->id, 'holder_name' => 'Lolo Bert', 'id_number' => 'OSCA-702', 'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Bert', 'last_name' => 'Lim', 'age' => 71, 'discount_id' => $senior->id,
            ]],
        ]);
        $claimB = $bookingExcl->discountClaims()->sole();

        $this->actingAs($admin)
            ->getJson(route('bookings.discount-claim-preview', [$bookingExcl, $claimB]))
            ->assertOk()
            ->assertJsonPath('preview.accommodation_price_centavos', 200000)
            ->assertJsonPath('preview.vat_exemption_centavos', 24000)
            ->assertJsonPath('preview.is_vat_waived', true)
            ->assertJsonPath('preview.statutory_discount_centavos', 40000)
            ->assertJsonPath('preview.total_savings_centavos', 64000)
            ->assertJsonPath('preview.updated_booking_total_centavos', 160000);
    }

    public function test_decline_discount_requires_reason_and_clears_when_valid(): void
    {
        $this->configureVat(TaxConfiguration::METHOD_INCLUSIVE, 12.0);
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist']);
        $unit = $this->makeUnit(2240.00, 1);
        $pwd = $this->makeDiscount('PWD Discount', 20.0);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $tourist->id,
            'check_in' => now()->addDays(22)->toDateString(),
            'check_out' => now()->addDays(23)->toDateString(),
            'guests_count' => 1,
            'payment_method' => 'cash',
            'discount_claims' => [[
                'discount_id' => $pwd->id, 'holder_name' => 'Ana Lim', 'id_number' => 'PWD-801', 'guest_index' => 1,
            ]],
            'guest_manifest' => [[
                'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Ana', 'last_name' => 'Lim', 'age' => 32, 'discount_id' => $pwd->id,
            ]],
        ]);
        $claim = $booking->discountClaims()->sole();

        // Missing or too-short decline reason returns 422
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claim]), [
                'decision' => 'rejected',
                'note' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claim]), [
                'decision' => 'rejected',
                'note' => 'No',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        // Valid decline reason succeeds cleanly and leaves total unchanged
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claim]), [
                'decision' => 'rejected',
                'note' => 'Uploaded PWD ID is expired',
            ])
            ->assertOk()
            ->assertJsonPath('financials.booking_total_centavos', 224000)
            ->assertJsonPath('financials.tax_exemption_centavos', 0)
            ->assertJsonPath('financials.statutory_discount_centavos', 0);

        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame('Uploaded PWD ID is expired', $claim->fresh()->rejection_reason);
    }

    public function test_admin_revision_js_immediate_validation_and_error_clearing_in_node_vm(): void
    {
        $jsPath = public_path('js/admin-revision.js');
        $this->assertFileExists($jsPath);

        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(process.argv[2], 'utf8');
const sandbox = {
    window: {},
    document: { addEventListener: () => {} },
    console,
    parseInt,
    Number,
    String,
    Boolean,
    Math,
    RegExp,
};
sandbox.window = sandbox;
vm.runInNewContext(source, sandbox);

const { validateDiscountClaimApproval, renderDiscountClaimPreviewHtml } = sandbox.window.AdminRev;

// 1. Single-occupancy requires NO eligible charge or calculation basis note
const singleRes = validateDiscountClaimApproval({
    guestsCount: 1,
    isMixed: false,
    maxQualifyingCentavos: 224000,
    guestAssigned: true,
    qualifyingPesosRaw: '',
    noteRaw: '',
});
assert.strictEqual(singleRes.valid, true);
assert.strictEqual(singleRes.qualifyingCentavos, null);
assert.strictEqual(Object.keys(singleRes.fieldErrors).length, 0);

// 2. Mixed-occupancy immediately flags missing amount & basis note
const mixedEmpty = validateDiscountClaimApproval({
    guestsCount: 2,
    isMixed: true,
    maxQualifyingCentavos: 224000,
    guestAssigned: true,
    qualifyingPesosRaw: '',
    noteRaw: '',
});
assert.strictEqual(mixedEmpty.valid, false);
assert.ok(mixedEmpty.fieldErrors.amount);
assert.ok(mixedEmpty.fieldErrors.note);

// 3. Mixed-occupancy flags over-limit amount immediately
const mixedOver = validateDiscountClaimApproval({
    guestsCount: 2,
    isMixed: true,
    maxQualifyingCentavos: 224000,
    guestAssigned: true,
    qualifyingPesosRaw: '2500.00',
    noteRaw: 'Half share',
});
assert.strictEqual(mixedOver.valid, false);
assert.ok(mixedOver.fieldErrors.amount);
assert.strictEqual(mixedOver.fieldErrors.note, undefined);

// 4. Correcting the input immediately clears all errors
const mixedFixed = validateDiscountClaimApproval({
    guestsCount: 2,
    isMixed: true,
    maxQualifyingCentavos: 224000,
    guestAssigned: true,
    qualifyingPesosRaw: '1120.00',
    noteRaw: '1 of 2 guests pro-rata share',
});
assert.strictEqual(mixedFixed.valid, true);
assert.strictEqual(mixedFixed.qualifyingCentavos, 112000);
assert.strictEqual(Object.keys(mixedFixed.fieldErrors).length, 0);

// 5. Preview HTML includes all required fields (and switches to Overpayment when overpaid)
const htmlRem = renderDiscountClaimPreviewHtml({
    accommodation_price_centavos: 224000,
    vat_exemption_centavos: 24000,
    statutory_discount_centavos: 40000,
    total_savings_centavos: 64000,
    updated_booking_total_centavos: 160000,
    total_paid_centavos: 112000,
    remaining_balance_centavos: 48000,
    overpayment_centavos: 0,
    discount_label: 'Senior Citizen (20%)',
});
assert.match(htmlRem, /Accommodation price/);
assert.match(htmlRem, /VAT exemption/);
assert.match(htmlRem, /Senior Citizen \(20%\)/);
assert.match(htmlRem, /Total savings/);
assert.match(htmlRem, /Updated booking total/);
assert.match(htmlRem, /Total paid/);
assert.match(htmlRem, /Remaining balance/);

const htmlOver = renderDiscountClaimPreviewHtml({
    accommodation_price_centavos: 224000,
    vat_exemption_centavos: 24000,
    statutory_discount_centavos: 40000,
    total_savings_centavos: 64000,
    updated_booking_total_centavos: 160000,
    total_paid_centavos: 224000,
    remaining_balance_centavos: 0,
    overpayment_centavos: 64000,
    discount_label: 'Senior Citizen (20%)',
});
assert.match(htmlOver, /Overpayment/);
assert.match(htmlOver, /₱640\.00/);
console.log('OK');
NODE;

        $tmp = tempnam(sys_get_temp_dir(), 'tbr_claim_vm_').'.js';
        file_put_contents($tmp, $script);
        try {
            $out = [];
            $code = 0;
            exec('node '.escapeshellarg($tmp).' '.escapeshellarg($jsPath).' 2>&1', $out, $code);
            $this->assertSame(0, $code, 'Node VM check failed: '.implode("\n", $out));
        } finally {
            @unlink($tmp);
        }
    }
}
