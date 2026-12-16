<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingChangeGuestAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    private function unit(string $name, int $rate, int $capacity = 2): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => $name, 'unit_type' => 'room', 'variant' => 'normal',
            'price_per_night' => $rate, 'max_adults' => $capacity, 'max_occupancy' => $capacity,
            'is_available' => true, 'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    private function guest(Booking $booking, string $name, int $age): BookingGuest
    {
        return $booking->guests()->create([
            'guest_index' => $booking->guests()->count() + 1, 'first_name' => $name, 'last_name' => 'Test',
            'age' => $age, 'guest_category' => BookingGuest::categoryForAge($age),
        ]);
    }

    private function discount(string $name, int $rate, bool $requiresId): Discount
    {
        return Discount::create([
            'name' => $name, 'type' => 'percent', 'value' => $rate, 'applies_to' => 'room', 'requires_id' => $requiresId,
            'discount_scope' => $requiresId ? Discount::SCOPE_PER_ID_SINGLE_UNIT : Discount::SCOPE_ENTIRE_BOOKING,
            'is_active' => true,
        ]);
    }

    private function claim(BookingGuest $guest, Discount $discount, ?int $basis): BookingDiscountClaim
    {
        $booking = $guest->booking;
        $claim = $booking->discountClaims()->create([
            'discount_id' => $discount->id, 'discount_name' => $discount->name, 'discount_value' => $discount->value,
            'discount_applies_to' => $discount->applies_to, 'holder_name' => $guest->fullName(), 'id_number' => 'TEST-'.$guest->id,
            'proof_path' => 'test/proof-'.$guest->id.'.png',
        ]);
        $guest->update(['booking_discount_claim_id' => $claim->id, 'discount_id' => $discount->id]);
        app(BookingService::class)->verifyDiscountClaim($claim, 'approved', 'Verified qualifying charge', null, $basis);

        return $claim->fresh();
    }

    private function allocate(?Booking $booking, AccommodationUnit $unit): array
    {
        return ['booking_id' => $booking?->id, 'unit_id' => $unit->id];
    }

    private function assign(BookingGuest $guest, ?AccommodationUnit $unit): array
    {
        return ['guest_key' => 'guest:'.$guest->id, 'unit_id' => $unit?->id];
    }

    public function test_guest_changes_validate_capacity_adults_availability_and_scope_before_they_commit(): void
    {
        $user = User::factory()->create(['role' => 'tourist']);
        Sanctum::actingAs($user);
        $first = $this->unit('First', 1200);
        $second = $this->unit('Second', 700, 1);
        $third = $this->unit('Third', 950);
        [$lead, $sibling] = app(BookingService::class)->createGroup([$first, $second], [
            'user_id' => $user->id, 'guests_count' => 3, 'adults' => 3, 'payment_method' => 'cash',
            'check_in' => now()->addDays(12)->toDateString(), 'check_out' => now()->addDays(13)->toDateString(),
        ]);
        $adult = $this->guest($lead, 'Adult', 30);
        $child = $this->guest($lead, 'Child', 13);
        $other = $this->guest($sibling, 'Other', 40);
        $endpoint = "/api/bookings/{$lead->id}/modify";
        $proposed = ['accommodations' => [$this->allocate($lead, $first), $this->allocate($sibling, $second), $this->allocate(null, $third)]];

        $this->postJson("$endpoint/preview", $proposed + ['guest_assignments' => [$this->assign($adult, $first), $this->assign($child, $second), $this->assign($other, $second)]])
            ->assertUnprocessable()->assertJsonValidationErrors('guest_assignments');
        $this->postJson("$endpoint/preview", $proposed + ['guest_assignments' => [$this->assign($adult, $first), $this->assign($child, $third), $this->assign($other, $second)]])
            ->assertUnprocessable()->assertJsonValidationErrors('guest_assignments');
        $this->postJson("$endpoint/preview", $proposed + ['guest_assignments' => [$this->assign($adult, null), $this->assign($other, $second)]])
            ->assertUnprocessable()->assertJsonValidationErrors('guest_assignments');

        $selection = [
            'accommodations' => [$this->allocate($lead, $first), $this->allocate(null, $third)],
            'guest_assignments' => [$this->assign($adult, $first), $this->assign($child, null), $this->assign($other, $third)],
        ];
        $quote = $this->postJson("$endpoint/preview", $selection)->assertOk()
            ->assertJsonPath('proposed.financials.booking_total_centavos', 215000);
        $this->assertDatabaseHas('booking_guests', ['id' => $child->id, 'booking_id' => $lead->id]);
        $third->update(['is_available' => false]);
        $this->postJson($endpoint, $selection + ['quote_token' => $quote->json('quote_token')])
            ->assertConflict()->assertJsonPath('code', 'room_unavailable');
        $third->update(['is_available' => true]);
        $token = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');
        $confirmation = $selection + ['quote_token' => $token];
        $this->postJson($endpoint, $confirmation)->assertOk()->assertJsonPath('financials.booking_total_centavos', 215000);
        $this->postJson($endpoint, $confirmation)->assertOk()->assertJsonPath('financials.booking_total_centavos', 215000);
        $this->assertDatabaseMissing('booking_guests', ['id' => $child->id]);
        $this->assertSame($third->id, $other->fresh()->booking->accommodation_unit_id);
        $this->assertSame(Booking::STATUS_CANCELLED, $sibling->fresh()->status);
        $this->assertSame(2, $lead->fresh()->groupSiblings()->count());
    }

    public function test_statutory_claim_moves_to_a_solo_room_and_recalculates_with_the_frozen_vat_rate_and_group_payment(): void
    {
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT', 'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE, 'vat_rate' => 12,
            'is_active' => true, 'effective_from' => now()->toDateString(),
        ]);
        Sanctum::actingAs($user = User::factory()->create(['role' => 'tourist']));
        $shared = $this->unit('Shared', 2240);
        $solo = $this->unit('Solo', 1120, 1);
        $senior = $this->discount('Senior Citizen', 20, true);
        $promotion = $this->discount('Ten percent rooms', 10, false);
        $booking = app(BookingService::class)->createRegular([
            'unit' => $shared, 'user_id' => $user->id, 'guests_count' => 2, 'adults' => 2,
            'payment_method' => 'cash', 'discount_id' => $promotion->id,
            'check_in' => now()->addDays(12)->toDateString(), 'check_out' => now()->addDays(13)->toDateString(),
        ]);
        $eligible = $this->guest($booking, 'Senior', 68);
        $companion = $this->guest($booking, 'Companion', 32);
        $claim = $this->claim($eligible, $senior, 112000);
        $payment = $booking->payment;
        $payment->update(['status' => 'success', 'metadata' => array_replace($payment->metadata ?? [], ['amount_collected' => 3400])]);
        $paymentBefore = $payment->fresh()->getAttributes();

        $selection = [
            'accommodations' => [$this->allocate($booking, $shared), $this->allocate(null, $solo)],
            'guest_assignments' => [$this->assign($eligible, $solo), $this->assign($companion, $shared)],
        ];
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $quote = $this->postJson("$endpoint/preview", $selection)->assertOk()
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 20000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 12000)
            ->assertJsonPath('proposed.financials.promotion_discount_centavos', 22400)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 281600)
            ->assertJsonPath('proposed.financials.overpayment_centavos', 58400);
        $this->assertSame($booking->id, $claim->fresh()->booking_id);
        $committed = $this->postJson($endpoint, $selection + ['quote_token' => $quote->json('quote_token')])->assertOk();
        foreach (['booking_total', 'statutory_discount', 'promotion_discount', 'tax_exemption', 'verified_payments', 'remaining_balance', 'overpayment'] as $field) {
            $committed->assertJsonPath("financials.${field}_centavos", $quote->json("proposed.financials.${field}_centavos"));
        }
        $this->assertSame($solo->id, $eligible->fresh()->booking->accommodation_unit_id);
        $this->assertSame($eligible->fresh()->booking_id, $claim->fresh()->booking_id);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame(112000, $claim->fresh()->verification_basis['amount_centavos']);
        $this->assertSame($claim->proof_path, $claim->fresh()->proof_path);
        $this->assertSame($paymentBefore, Payment::findOrFail($payment->id)->getAttributes());
    }

    public function test_shared_charge_changes_need_a_new_basis_and_only_one_overlapping_claim_applies(): void
    {
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT', 'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE, 'vat_rate' => 12,
            'is_active' => true, 'effective_from' => now()->toDateString(),
        ]);
        Sanctum::actingAs($user = User::factory()->create(['role' => 'tourist']));
        $first = $this->unit('First', 1120);
        $second = $this->unit('Second', 2240);
        [$lead, $sibling] = app(BookingService::class)->createGroup([$first, $second], [
            'user_id' => $user->id, 'guests_count' => 2, 'adults' => 2, 'payment_method' => 'cash',
            'check_in' => now()->addDays(12)->toDateString(), 'check_out' => now()->addDays(13)->toDateString(),
        ]);
        $senior = $this->guest($lead, 'Senior', 70);
        $pwd = $this->guest($sibling, 'Adult', 35);
        $seniorClaim = $this->claim($senior, $this->discount('Senior Citizen', 20, true), null);
        $pwdClaim = $this->claim($pwd, $this->discount('PWD', 20, true), null);

        $endpoint = "/api/bookings/{$lead->id}/modify";
        $selection = [
            'accommodations' => [$this->allocate($sibling, $second)],
            'guest_assignments' => [$this->assign($senior, $second), $this->assign($pwd, $second)],
        ];
        $preview = $this->postJson("$endpoint/preview", $selection)->assertOk()
            ->assertJsonPath('proposed.financials.booking_total_centavos', 224000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 0)
            ->assertJsonCount(2, 'proposed.financials.pending_discounts')
            ->assertJsonPath('proposed.financials.pending_discounts.0.review_reason', 'shared_charge_changed');
        $this->postJson($endpoint, $selection + ['quote_token' => $preview->json('quote_token')])->assertOk();
        $this->assertSame($second->id, $lead->fresh()->accommodation_unit_id);
        $this->assertSame($lead->id, $pwd->fresh()->booking_id);
        $this->assertSame('pending', $seniorClaim->fresh()->status);
        $this->assertTrue($seniorClaim->fresh()->verification_basis['identity_verified']);
        $this->assertSame('pending', $pwdClaim->fresh()->status);

        foreach ([$seniorClaim, $pwdClaim] as $claim) {
            app(BookingService::class)->verifyDiscountClaim($claim->fresh(), 'approved', 'Verified shared eligible charge', null, 112000);
        }
        $bill = $lead->fresh()->financialSummary()['financials'];
        $this->assertSame(20000, $bill['statutory_discount_centavos']);
        $this->assertSame(12000, $bill['tax_exemption_centavos']);

        $selection = [
            'accommodations' => [$this->allocate($lead, $first)],
            'guest_assignments' => [$this->assign($senior, null), $this->assign($pwd, $first)],
        ];
        $token = $this->postJson("$endpoint/preview", $selection)->assertOk()
            ->assertJsonPath('proposed.financials.booking_total_centavos', 80000)->json('quote_token');
        $this->postJson($endpoint, $selection + ['quote_token' => $token])
            ->assertOk()->assertJsonPath('financials.booking_total_centavos', 80000);
        $this->assertSame('rejected', $seniorClaim->fresh()->status);
        $this->assertSame('approved', $pwdClaim->fresh()->status);
        $this->assertSame(112000, $pwdClaim->fresh()->verification_basis['amount_centavos']);
    }

    public function test_tbr_e39f8e2c_extension_from_one_to_three_nights_preserves_senior_discount_vat_exemption_and_full_lifecycle(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT', 'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE, 'vat_rate' => 12,
            'is_active' => true, 'effective_from' => now()->toDateString(),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'tourist']);
        $room2 = $this->unit('ROOM 2', 1500, 2);
        $room4 = $this->unit('ROOM 4', 1500, 2);
        $senior = $this->discount('Senior Citizen Discount', 20, true);
        $checkIn = now()->addDays(10)->toDateString();
        $checkOut1 = now()->addDays(11)->toDateString();
        $checkOut3 = now()->addDays(13)->toDateString();

        [$lead, $sibling] = app(BookingService::class)->createGroup([$room2, $room4], [
            'user_id' => $user->id, 'guests_count' => 2, 'adults' => 2,
            'payment_method' => 'gcash', 'payment_plan' => 'down',
            'check_in' => $checkIn, 'check_out' => $checkOut1,
        ]);
        $guestRoom2 = $this->guest($lead, 'Fionn', 28);
        $guestRoom4 = $this->guest($sibling, 'Louie', 60);
        $seniorClaim = $this->claim($guestRoom4, $senior, null);

        // Simulate existing verified payments totaling ₱1,350.00 (₱750 on Room 2 + ₱600 on Room 4)
        $lead->payment->update(['status' => 'success', 'amount' => 750.00, 'metadata' => array_replace($lead->payment->metadata ?? [], ['amount_collected' => 750.00, 'paid_amount' => 750.00, 'payment_plan' => 'down', 'down_payment_percent' => 50])]);
        $sibling->payment->update(['status' => 'success', 'amount' => 600.00, 'metadata' => array_replace($sibling->payment->metadata ?? [], ['amount_collected' => 600.00, 'paid_amount' => 600.00, 'payment_plan' => 'down', 'down_payment_percent' => 50])]);
        $lead->update(['status' => Booking::STATUS_PAID]);
        $sibling->update(['status' => Booking::STATUS_PAID]);
        $leadPayBefore = $lead->payment->fresh()->getAttributes();
        $sibPayBefore = $sibling->payment->fresh()->getAttributes();

        Sanctum::actingAs($user);
        $endpoint = "/api/bookings/{$lead->id}/modify";

        // 1. Legacy reschedule/extension payload (exact TBR-E39F8E2C Quote #7 shape)
        $legacySelection = [
            'new_accommodation_unit_id' => $room2->id,
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => $checkOut3,
        ];
        $this->postJson("$endpoint/preview", $legacySelection)
            ->assertOk()
            ->assertJsonPath('proposed.financials.accommodation_subtotal_centavos', 900000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 48214)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 80357)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 771429)
            ->assertJsonPath('proposed.financials.verified_payments_centavos', 135000)
            ->assertJsonPath('proposed.financials.additional_deposit_centavos', 250715)
            ->assertJsonPath('proposed.financials.remaining_balance_centavos', 636429);

        // 2. Modern guest-assignment extension payload produces identical centavos
        $modernSelection = [
            'accommodations' => [$this->allocate($lead, $room2), $this->allocate($sibling, $room4)],
            'guest_assignments' => [$this->assign($guestRoom2, $room2), $this->assign($guestRoom4, $room4)],
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => $checkOut3,
        ];
        $quote = $this->postJson("$endpoint/preview", $modernSelection)
            ->assertOk()
            ->assertJsonPath('proposed.financials.accommodation_subtotal_centavos', 900000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 48214)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 80357)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 771429)
            ->assertJsonPath('proposed.financials.verified_payments_centavos', 135000)
            ->assertJsonPath('proposed.financials.additional_deposit_centavos', 250715)
            ->assertJsonPath('proposed.financials.remaining_balance_centavos', 636429);

        // 3. Commit stages additional deposit while keeping original 1-night reservation active
        $staged = $this->postJson($endpoint, $modernSelection + ['quote_token' => $quote->json('quote_token')])
            ->assertAccepted()
            ->assertJsonPath('status', 'awaiting_payment')
            ->assertJsonPath('additional_deposit_centavos', 250715);
        $depositPayment = Payment::findOrFail($staged->json('payment_id'));
        $this->assertSame(1, (int) $lead->fresh()->nights_count);
        $this->assertSame(1, (int) $sibling->fresh()->nights_count);

        // Duplicate modification request is blocked in both actions & commit
        $this->getJson("/api/bookings/{$lead->id}/actions")
            ->assertOk()
            ->assertJsonPath('actions.modify.allowed', false)
            ->assertJsonPath('pending_modification.payment_id', $depositPayment->id);
        $dupToken = $this->postJson("$endpoint/preview", $modernSelection)->assertOk()->json('quote_token');
        $this->postJson($endpoint, $modernSelection + ['quote_token' => $dupToken])
            ->assertConflict()->assertJsonPath('code', 'duplicate_submission');

        // My Bookings shows pending modification while original stay remains active
        $this->actingAs($user, 'web')
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Pending Modification')
            ->assertSee('Pay Additional Deposit');

        // 4. Guest submits deposit proof; admin verifies deposit -> atomic update to 3 nights
        $this->actingAs($user, 'web')
            ->post(route('tourist.payments.upload-proof', $depositPayment), [
                'from' => 'page',
                'amount_sent' => '2507.15',
                'reference_number' => '9876543210123',
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('deposit.jpg'),
            ])->assertSessionHasNoErrors();

        $this->actingAs($admin, 'web')
            ->get(route('payments.show', $depositPayment))
            ->assertOk()
            ->assertSee('Pending Modification Deposit')
            ->assertSee('₱482.14')
            ->assertSee('₱803.57');

        $this->actingAs($admin, 'web')
            ->post(route('payments.approve', $depositPayment))
            ->assertSessionHas('success');

        // 5. Committed reservation matches preview, preserves historical payments & verified identity
        $lead->refresh();
        $sibling->refresh();
        $this->assertSame(3, (int) $lead->nights_count);
        $this->assertSame(3, (int) $sibling->nights_count);
        $this->assertSame('approved', $seniorClaim->fresh()->status);
        $this->assertSame(450000, $seniorClaim->fresh()->verification_basis['amount_centavos']);
        $this->assertSame(803.57, (float) $seniorClaim->fresh()->computed_amount);
        $this->assertSame($leadPayBefore, Payment::findOrFail($lead->payment->id)->getAttributes());
        $this->assertSame($sibPayBefore, Payment::findOrFail($sibling->payment->id)->getAttributes());

        $fin = $lead->financialSummary()['financials'];
        $this->assertSame(900000, $fin['accommodation_subtotal_centavos']);
        $this->assertSame(48214, $fin['tax_exemption_centavos']);
        $this->assertSame(80357, $fin['statutory_discount_centavos']);
        $this->assertSame(771429, $fin['booking_total_centavos']);
        $this->assertSame(385715, $fin['verified_payments_centavos']); // 1350.00 + 2507.15
        $this->assertSame(385714, $fin['remaining_balance_centavos']);

        // Printable receipt & My Bookings reflect VAT exemption, statutory discount, and individual payment transactions
        $this->actingAs($user, 'web')
            ->get(route('tourist.bookings.receipt', $lead))
            ->assertOk()
            ->assertSee('VAT Exemption')
            ->assertSee('−₱482.14')
            ->assertSee('Approved Statutory Discount')
            ->assertSee('−₱803.57')
            ->assertSee('Individual Payment Transactions')
            ->assertSee('9876543210123');
    }

    public function test_verified_deposit_when_modification_fails_credits_money_and_enables_refund_and_declined_deposit_preserves_booking(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'tourist']);
        $roomA = $this->unit('Room A', 1000, 2);
        $roomB = $this->unit('Room B', 2000, 2);
        $checkIn = now()->addDays(15)->toDateString();
        $checkOut = now()->addDays(16)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'unit' => $roomA, 'user_id' => $user->id, 'guests_count' => 1, 'adults' => 1,
            'payment_method' => 'gcash', 'payment_plan' => 'down',
            'check_in' => $checkIn, 'check_out' => $checkOut,
        ]);
        $guest = $this->guest($booking, 'Alex', 30);
        app(BookingService::class)->approvePayment($booking->payment->fresh());

        Sanctum::actingAs($user);
        $endpoint = "/api/bookings/{$booking->id}/modify";
        $selection = [
            'accommodations' => [$this->allocate($booking, $roomB)],
            'guest_assignments' => [$this->assign($guest, $roomB)],
        ];

        // Case 1: Admin declines modification deposit -> original booking stays intact & paid
        $quote1 = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');
        $dep1 = Payment::findOrFail($this->postJson($endpoint, $selection + ['quote_token' => $quote1])->assertAccepted()->json('payment_id'));
        app(BookingService::class)->rejectPayment($dep1, false, 'Receipt unreadable');
        $this->assertSame(Booking::STATUS_PAID, $booking->fresh()->status);
        $this->assertSame($roomA->id, $booking->fresh()->accommodation_unit_id);
        $this->assertSame('failed', $dep1->fresh()->status);

        // Case 2: Deposit IS verified, but Room B became unavailable -> original stays active, payment credited, overpayment/credit accounted for
        $quote2 = $this->postJson("$endpoint/preview", $selection)->assertOk()->json('quote_token');
        $dep2 = Payment::findOrFail($this->postJson($endpoint, $selection + ['quote_token' => $quote2])->assertAccepted()->json('payment_id'));
        $this->actingAs($user, 'web')->post(route('tourist.payments.upload-proof', $dep2), [
            'from' => 'page', 'amount_sent' => '500.00', 'reference_number' => '1122334455667',
            'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('dep2.jpg'),
        ])->assertSessionHasNoErrors();

        // Room B becomes unavailable before staff approves deposit
        $roomB->update(['is_available' => false]);
        $this->actingAs($admin, 'web')->post(route('payments.approve', $dep2))->assertSessionHas('success');

        // Original booking stays Room A (₱1,000), BOTH ₱500 payments verified = ₱1,000 paid (0 balance, fully accounted for)
        $this->assertSame($roomA->id, $booking->fresh()->accommodation_unit_id);
        $this->assertSame(100000, $booking->fresh()->financialSummary()['financials']['verified_payments_centavos']);
        $this->assertSame(0, $booking->fresh()->financialSummary()['financials']['remaining_balance_centavos']);
        $this->assertSame('review_required', \App\Models\BookingChangeQuote::where('deposit_payment_id', $dep2->id)->sole()->result['status']);

        $this->actingAs($user, 'web')
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Modification Deposit Verified — Action Required');
    }

    public function test_standalone_extension_preview_preserves_verified_senior_vat_exemption_and_discount(): void
    {
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT', 'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE, 'vat_rate' => 12,
            'is_active' => true, 'effective_from' => now()->toDateString(),
        ]);

        $user = User::factory()->create(['role' => 'tourist']);
        $unit = $this->unit('Room Ext', 1500, 2);
        $senior = $this->discount('Senior Citizen Discount', 20, true);
        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit, 'user_id' => $user->id, 'guests_count' => 1, 'adults' => 1,
            'payment_method' => 'cash', 'status' => Booking::STATUS_CHECKED_IN,
            'check_in' => now()->toDateString(), 'check_out' => now()->addDay()->toDateString(),
        ]);
        $guest = $this->guest($booking, 'Lola', 68);
        $this->claim($guest, $senior, null);

        // Extending by 2 nights (₱3,000 VAT-inclusive -> VAT-excl ₱2,678.57, VAT exempt ₱321.43, 20% discount ₱535.71 -> ₱2,142.86)
        $preview = app(\App\Services\BookingExtensionService::class)->preview($booking->fresh(), now()->addDays(3)->toDateString());
        $this->assertSame(2142.86, $preview['amount_due']);
        $this->assertSame(535.71, $preview['price_breakdown']['discount_amount']);
        $this->assertSame(321.43, $preview['price_breakdown']['tax']['tax_exemption_amount']);
    }

    public function test_booking_change_party_js_validates_capacity_unassigned_and_adult_rules_in_node_vm(): void
    {
        $jsPath = public_path('js/booking-change-party.js');
        $this->assertFileExists($jsPath);

        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(process.argv[2], 'utf8');
const sandbox = { window: {}, console, Intl, Number, String, Boolean, Math, Map, Set, Array, Object };
sandbox.window = sandbox;
vm.runInNewContext(source, sandbox);

const makeNode = () => ({ innerHTML: '', textContent: '', hidden: false, disabled: false, focus: () => {} });
const nodes = {
    '[data-party-stays]': makeNode(),
    '[data-party-add]': makeNode(),
    '[data-party-add-row]': makeNode(),
    '[data-party-guests]': makeNode(),
    '[data-party-error]': makeNode(),
};
const root = {
    querySelector: (sel) => nodes[sel] || null,
    onchange: null,
    onclick: null,
};
let changes = 0;
const meta = {
    can_change: true,
    can_add_room: true,
    stay_type: 'night',
    group_units: [
        { booking_id: 1, unit_id: 10 },
        { booking_id: 2, unit_id: 20 },
    ],
    guest_roster: {
        'guest:1': { id: 1, booking_id: 1, unit_id: 10, name: 'Adult A', adult: true, discount_name: null, discount_status: null },
        'guest:2': { id: 2, booking_id: 2, unit_id: 20, name: 'Senior B', adult: true, discount_name: 'Senior Citizen', discount_status: 'approved' },
    },
};
const catalog = [
    { id: 10, name: 'ROOM 2', capacity: 1, available: true, hourly: false, rate: 1500 },
    { id: 20, name: 'ROOM 4', capacity: 2, available: true, hourly: false, rate: 1500 },
    { id: 30, name: 'ROOM 5', capacity: 2, available: true, hourly: false, rate: 2000 },
];

const editor = sandbox.window.createBookingChangeParty(root, meta, catalog, () => { changes++; });
assert.strictEqual(editor.error(), '');
assert.match(nodes['[data-party-stays]'].innerHTML, /1 of 1 guests · 0 slots left/);
assert.match(nodes['[data-party-guests]'].innerHTML, /Senior Citizen · Verified/);
// ROOM 2 is at capacity (1/1), so it must be disabled as a transfer destination for Senior B
assert.match(nodes['[data-party-guests]'].innerHTML, /value="10"[^>]*disabled/);

// Removing ROOM 4 makes Senior B temporarily unassigned and blocks Review Changes
root.onclick({ target: { closest: () => ({ dataset: { partyRemove: '1' } }) } });
assert.match(editor.error(), /Assign or remove every guest/);
assert.ok(changes >= 1);

// Adding ROOM 5 and assigning Senior B to ROOM 5 immediately clears error
root.onchange({ target: { dataset: { partyAdd: '' }, value: '30' } });
root.onchange({ target: { dataset: { partyGuest: '1' }, value: '30' } });
assert.strictEqual(editor.error(), '');
const payload = editor.payload();
assert.strictEqual(payload.accommodations.length, 2);
assert.strictEqual(payload.guest_assignments.find(g => g.guest_key === 'guest:2').unit_id, 30);
console.log('OK');
NODE;

        $tmp = tempnam(sys_get_temp_dir(), 'tbr_party_vm_').'.js';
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
