<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\NotificationModel;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountIdVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seedScenario(): array
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            ['name' => 'GCash', 'icon' => 'bi-wallet2', 'is_active' => true, 'sort_order' => 1]
        );

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM 09',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 4,
            'max_children' => 2,
            'max_occupancy' => 6,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        $discount = Discount::create([
            'name' => 'Senior Citizen',
            'code' => 'SENIOR20',
            'type' => 'percentage',
            'value' => 20,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);

        return [$admin, $guest, $unit, $discount];
    }

    public function test_online_id_required_discount_is_deferred_until_admin_approves_id(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();

        $checkIn = now('Asia/Manila')->addDays(5)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(6)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Juan Dela Cruz',
            'discount_id_number' => 'SC-2026-0091',
            'discount_proof_path' => 'discount-proofs/senior-id-sample.jpg',
            'discount_verification_status' => 'pending',
        ]);

        $booking->refresh();
        $payment = $booking->payment()->firstOrFail();

        // Deferred: discount is NOT yet deducted before approval
        $this->assertSame('pending', $booking->discount_verification_status);
        $this->assertTrue($booking->needsDiscountApproval());
        $this->assertSame($discount->id, (int) $booking->discount_id);
        $this->assertEquals(0.0, (float) $booking->discount_amount);
        $this->assertEquals(2000.0, (float) $booking->total_amount);
        $this->assertEquals(1000.0, (float) $payment->amount); // 50% of 2000
        $this->assertSame('discount-proofs/senior-id-sample.jpg', $booking->discount_proof_path);

        // Both Payments Review page and Bookings page expose the ID proof and approval action
        $this->actingAs($admin)
            ->get(route('payments.show', $payment))
            ->assertOk()
            ->assertSee('Pending ID Approval (Discount Not Yet Applied)')
            ->assertSee('Juan Dela Cruz')
            ->assertSee('SC-2026-0091')
            ->assertSee('/storage/discount-proofs/senior-id-sample.jpg')
            ->assertSee('Approve ID &amp; Apply Discount', false);

        $this->actingAs($admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('data-discount-holder="Juan Dela Cruz"', false)
            ->assertSee('data-discount-id-number="SC-2026-0091"', false)
            ->assertSee('data-discount-proof="/storage/discount-proofs/senior-id-sample.jpg"', false)
            ->assertSee('Approve ID &amp; Apply Discount', false);

        // Admin approves the ID -> 20% discount (₱400) is applied now
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), [
                'decision' => 'approved',
                'notes' => 'Valid OSCA ID matched',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking->refresh();
        $payment->refresh();

        $this->assertSame('approved', $booking->discount_verification_status);
        $this->assertFalse($booking->needsDiscountApproval());
        $this->assertEquals(400.0, (float) $booking->discount_amount);
        $this->assertEquals(1600.0, (float) $booking->total_amount);
        $this->assertEquals(1600.0, (float) ($payment->metadata['stay_total'] ?? 0));
        $this->assertEquals(800.0, (float) $payment->amount); // 50% of 1600
        $this->assertEquals(800.0, (float) ($payment->metadata['balance'] ?? 0));

        // Guest receives notification of approved discount
        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)
                ->where('title', 'Discount ID Approved')
                ->exists()
        );
    }

    public function test_rejecting_pending_discount_id_keeps_full_undiscounted_total(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();

        $checkIn = now('Asia/Manila')->addDays(8)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(9)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Maria Clara',
            'discount_id_number' => 'PWD-0001',
            'discount_proof_path' => 'discount-proofs/pwd-blurry.jpg',
            'discount_verification_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), [
                'decision' => 'rejected',
                'notes' => 'Photo is unreadable',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking->refresh();
        $payment = $booking->payment()->firstOrFail();

        $this->assertSame('rejected', $booking->discount_verification_status);
        $this->assertFalse($booking->needsDiscountApproval());
        $this->assertEquals(0.0, (float) $booking->discount_amount);
        $this->assertEquals(2000.0, (float) $booking->total_amount);
        // Even if guest tampers and sends payment_plan=full, server enforces 50% downpayment when ID is pending
        $this->assertEquals(1000.0, (float) $payment->amount);
        $this->assertSame('down', $payment->metadata['payment_plan'] ?? null);
        $this->assertEquals(1000.0, (float) ($payment->metadata['balance'] ?? 0));

        $this->assertTrue(
            NotificationModel::where('user_id', $guest->id)
                ->where('title', 'Discount ID Rejected')
                ->exists()
        );
    }

    public function test_pending_id_discount_locks_payment_plan_to_downpayment_even_if_full_requested(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();

        $checkIn = now('Asia/Manila')->addDays(12)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(13)->toDateString();

        // Guest attempts to submit 'full' payment plan with an unverified Senior ID
        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Pedro Penduko',
            'discount_id_number' => 'SC-9988',
            'discount_proof_path' => 'discount-proofs/pedro.jpg',
            'discount_verification_status' => 'pending',
        ]);

        $payment = $booking->payment()->firstOrFail();

        // Locked to 50% downpayment (₱1,000 now, ₱1,000 balance)
        $this->assertSame('down', $payment->metadata['payment_plan'] ?? null);
        $this->assertEquals(1000.0, (float) $payment->amount);
        $this->assertEquals(1000.0, (float) ($payment->metadata['balance'] ?? 0));

        // Simulate guest paying the 50% downpayment (₱1,000 collected)
        $payment->update(['status' => 'success']);

        // Admin approves ID -> ₱400 discount deducted cleanly from the ₱1,000 balance -> ₱600 remaining, ₱0 refund
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), [
                'decision' => 'approved',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking->refresh();
        $payment->refresh();

        $this->assertEquals(400.0, (float) $booking->discount_amount);
        $this->assertEquals(1600.0, (float) $booking->total_amount);
        $this->assertEquals(600.0, (float) ($payment->metadata['balance'] ?? 0));
        $this->assertEmpty($payment->metadata['discount_overpayment_refund'] ?? null);
    }

    public function test_ten_guests_ten_rooms_with_one_senior_id_discounts_only_one_room(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();
        $discount->update(['discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT, 'max_units_per_id' => 1]);

        $units = [$unit];
        for ($i = 2; $i <= 10; $i++) {
            $units[] = AccommodationUnit::create([
                'unit_number' => 'ROOM ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'unit_type' => 'room',
                'variant' => 'deluxe',
                'max_adults' => 4,
                'max_children' => 2,
                'max_occupancy' => 6,
                'price_per_night' => 2000,
                'price_per_hour' => 300,
                'is_available' => true,
            ]);
        }

        $checkIn = now('Asia/Manila')->addDays(15)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(16)->toDateString();

        $group = app(BookingService::class)->createGroup($units, [
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 10,
            'adults' => 10,
            'children' => 0,
            'payment_method' => 'gcash',
            'payment_plan' => 'full', // must be locked to downpayment for all 10 rooms
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Lolo Jose',
            'discount_id_number' => 'OSCA-1001',
            'discount_proof_path' => 'discount-proofs/lolo-jose.jpg',
            'discount_verification_status' => 'pending',
            'eligible_discount_guests' => 1,
        ]);

        $this->assertCount(10, $group);

        // Only Room #1 has the Senior ID attached; Rooms #2-#10 have NO discount
        $this->assertSame($discount->id, (int) $group[0]->discount_id);
        $this->assertSame('pending', $group[0]->discount_verification_status);
        for ($i = 1; $i < 10; $i++) {
            $this->assertNull($group[$i]->discount_id);
            $this->assertEquals(0.0, (float) $group[$i]->discount_amount);
            $this->assertEquals(2000.0, (float) $group[$i]->total_amount);
            $this->assertSame('down', $group[$i]->payment->metadata['payment_plan'] ?? null);
        }

        // Simulate 50% downpayment paid across the group (₱10,000 paid, ₱10,000 balance)
        foreach ($group as $b) {
            $b->payment->update(['status' => 'success']);
        }

        // Admin approves Room #1's Senior ID -> ONLY ₱400 deducted (NOT ₱4,000!)
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $group[0]), ['decision' => 'approved'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $totalAfter = 0.0;
        $balanceAfter = 0.0;
        foreach ($group as $b) {
            $b->refresh();
            $p = $b->payment()->firstOrFail();
            $totalAfter += (float) $b->total_amount;
            $balanceAfter += (float) ($p->metadata['balance'] ?? 0);
        }

        $this->assertEquals(19600.0, round($totalAfter, 2));   // ₱20,000 - ₱400
        $this->assertEquals(9600.0, round($balanceAfter, 2));  // ₱10,000 - ₱400
    }

    public function test_ten_rooms_with_three_senior_ids_two_approved_one_rejected_discounts_only_two_rooms(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();
        $discount->update(['discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT, 'max_units_per_id' => 1]);

        $units = [$unit];
        for ($i = 2; $i <= 10; $i++) {
            $units[] = AccommodationUnit::create([
                'unit_number' => 'ROOM ' . str_pad((string) ($i + 20), 2, '0', STR_PAD_LEFT),
                'unit_type' => 'room',
                'variant' => 'deluxe',
                'max_adults' => 4,
                'max_children' => 2,
                'max_occupancy' => 6,
                'price_per_night' => 2000,
                'price_per_hour' => 300,
                'is_available' => true,
            ]);
        }

        $checkIn = now('Asia/Manila')->addDays(20)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(21)->toDateString();

        $group = app(BookingService::class)->createGroup($units, [
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 10,
            'adults' => 10,
            'children' => 0,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Senior One',
            'discount_id_number' => 'OSCA-01',
            'discount_proof_path' => 'discount-proofs/s1.jpg',
            'discount_verification_status' => 'pending',
            'eligible_discount_guests' => 3,
            'discount_additional_ids' => [
                ['holder_name' => 'Senior Two', 'id_number' => 'OSCA-02', 'proof_path' => 'discount-proofs/s2.jpg'],
                ['holder_name' => 'Senior Three', 'id_number' => 'OSCA-03', 'proof_path' => 'discount-proofs/s3.jpg'],
            ],
        ]);

        // Rooms 0, 1, 2 hold the 3 individual Senior IDs; Rooms 3..9 have NO discount
        $this->assertSame('Senior One', $group[0]->discount_holder_name);
        $this->assertSame('Senior Two', $group[1]->discount_holder_name);
        $this->assertSame('Senior Three', $group[2]->discount_holder_name);
        for ($i = 3; $i < 10; $i++) {
            $this->assertNull($group[$i]->discount_id);
        }

        // Lead payment review page displays all 3 uploaded IDs for individual review
        $this->actingAs($admin)
            ->get(route('payments.show', $group[0]->payment))
            ->assertOk()
            ->assertSee('Discount IDs (3)')
            ->assertSee('Senior One')
            ->assertSee('Senior Two')
            ->assertSee('Senior Three');

        foreach ($group as $b) {
            $b->payment->update(['status' => 'success']);
        }

        // Approve #1 and #2, Reject #3
        $this->actingAs($admin)->post(route('bookings.discount-verify', $group[0]), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($admin)->post(route('bookings.discount-verify', $group[1]), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($admin)->post(route('bookings.discount-verify', $group[2]), ['decision' => 'rejected'])->assertRedirect();

        $totalAfter = 0.0;
        $balanceAfter = 0.0;
        foreach ($group as $b) {
            $b->refresh();
            $p = $b->payment()->firstOrFail();
            $totalAfter += (float) $b->total_amount;
            $balanceAfter += (float) ($p->metadata['balance'] ?? 0);
        }

        $this->assertEquals(19200.0, round($totalAfter, 2));  // ₱20,000 - ₱800 (2 rooms)
        $this->assertEquals(9200.0, round($balanceAfter, 2)); // ₱10,000 - ₱800
        $summary = $group[0]->fresh()->financialSummary();
        $this->assertSame('partially_paid', $summary['payment_status']);
        $this->assertSame(1920000, $summary['financials']['booking_total_centavos']);
        $this->assertSame(1000000, $summary['financials']['verified_payments_centavos']);
        $this->assertSame(0, $summary['financials']['completed_refunds_centavos']);
        $this->assertSame(920000, $summary['financials']['remaining_balance_centavos']);
        $this->assertSame(0, $summary['financials']['overpayment_centavos']);
        $this->assertSame(80000, $summary['financials']['promotion_discount_centavos'] + $summary['financials']['statutory_discount_centavos']);
        $this->assertSame(0, $summary['financials']['modification_fee_centavos'] + $summary['financials']['reschedule_fee_centavos']);
        $this->assertFalse($group[0]->refundRequests()->exists());
    }

    public function test_proportional_guest_share_discounts_only_one_fourth_of_room_for_one_senior_of_four_guests(): void
    {
        [$admin, $guest, $unit, $discount] = $this->seedScenario();
        $discount->update(['discount_scope' => Discount::SCOPE_PER_ELIGIBLE_GUEST_SHARE]);

        $checkIn = now('Asia/Manila')->addDays(25)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(26)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 4,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_id' => $discount->id,
            'discount_holder_name' => 'Lola Rosa',
            'discount_id_number' => 'OSCA-444',
            'discount_proof_path' => 'discount-proofs/lola-rosa.jpg',
            'discount_verification_status' => 'pending',
            'eligible_discount_guests' => 1,
        ]);

        $booking->payment->update(['status' => 'success']);

        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), ['decision' => 'approved'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking->refresh();
        $payment = $booking->payment()->firstOrFail();

        // ₱2,000 × (1/4 guests) × 20% = ₱100.00 discount
        $this->assertEquals(100.0, (float) $booking->discount_amount);
        $this->assertEquals(1900.0, (float) $booking->total_amount);
        $this->assertEquals(900.0, (float) ($payment->metadata['balance'] ?? 0));
    }

    public function test_mixed_grandma_senior_and_two_students_in_shared_room_supports_individual_approve_and_reject(): void
    {
        [$admin, $guest, $unit, $seniorDiscount] = $this->seedScenario();
        $seniorDiscount->update(['discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT]);

        $studentDiscount = Discount::create([
            'name' => 'Student Discount',
            'type' => 'percent',
            'value' => 10,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);

        $checkIn = now('Asia/Manila')->addDays(30)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(31)->toDateString();

        // 1 room (₱2,000), 4 guests: 1 Grandma (Senior 20%) + 2 Students (10% each) + 1 Regular Adult
        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $unit,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 4,
            'payment_method' => 'gcash',
            'payment_plan' => 'full', // must be locked to 50% downpayment
            'discount_claims' => [
                [
                    'discount_id' => $seniorDiscount->id,
                    'holder_name' => 'Grandma Maria',
                    'id_number' => 'OSCA-1234',
                    'proof_path' => 'discount-proofs/grandma.jpg',
                ],
                [
                    'discount_id' => $studentDiscount->id,
                    'holder_name' => 'Student Juan',
                    'id_number' => 'STU-5678',
                    'proof_path' => 'discount-proofs/juan.jpg',
                ],
                [
                    'discount_id' => $studentDiscount->id,
                    'holder_name' => 'Student Ana',
                    'id_number' => 'STU-9012',
                    'proof_path' => 'discount-proofs/ana.jpg',
                ],
            ],
        ]);

        $booking->refresh();
        $payment = $booking->payment()->firstOrFail();
        $claims = $booking->discountClaims()->orderBy('id')->get();

        $this->assertCount(3, $claims);
        $this->assertTrue($booking->needsDiscountApproval());
        $this->assertEquals(0.0, (float) $booking->discount_amount);
        $this->assertEquals(2000.0, (float) $booking->total_amount);
        $this->assertSame('down', $payment->metadata['payment_plan'] ?? null);
        $this->assertEquals(1000.0, (float) $payment->amount);

        // Payments review page lists all 3 individual claims
        $this->actingAs($admin)
            ->get(route('payments.show', $payment))
            ->assertOk()
            ->assertSee('Discount Claims (3)')
            ->assertSee('verify each statutory discount claim individually')
            ->assertDontSee('Approve All Eligible Pending IDs')
            ->assertSee('Grandma Maria')
            ->assertSee('Student Juan')
            ->assertSee('Student Ana');

        // Guest pays 50% downpayment (₱1,000)
        $payment->update(['status' => 'success']);

        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claims[0]]), ['decision' => 'approved'])
            ->assertUnprocessable()->assertJsonValidationErrors('qualifying_amount_centavos');
        $this->assertSame('pending', $claims[0]->fresh()->status);

        $unit->update(['price_per_night' => 8000]);
        // Admin approves Grandma (-₱100) and Student Juan (-₱50), rejects Student Ana (₱0)
        $this->actingAs($admin)
            ->post(route('bookings.discount-claim-verify', [$booking, $claims[0]]), [
                'decision' => 'approved', 'qualifying_amount_centavos' => 50000, 'note' => 'Documented eligible room charge.',
            ])
            ->assertRedirect();
        $this->actingAs($admin)
            ->post(route('bookings.discount-claim-verify', [$booking, $claims[1]]), [
                'decision' => 'approved', 'qualifying_amount_centavos' => 50000, 'note' => 'Same eligible room charge.',
            ])
            ->assertRedirect();
        $this->actingAs($admin)
            ->post(route('bookings.discount-claim-verify', [$booking, $claims[2]]), [
                'decision' => 'rejected',
                'note' => 'Expired school ID',
            ])
            ->assertRedirect();

        $booking->refresh();
        $payment->refresh();

        $this->assertSame('approved', $booking->discount_verification_status);
        $this->assertFalse($booking->needsDiscountApproval());
        // Both claims cover the same charge. Apply the greater documented deduction once.
        $this->assertEquals(100.0, (float) $booking->discount_amount);
        $this->assertEquals(1900.0, (float) $booking->total_amount);
        $this->assertEquals(900.0, (float) ($payment->metadata['balance'] ?? 0));
        $this->assertEquals(0, (float) $claims[1]->fresh()->computed_amount);
    }

    public function test_mixed_grandma_and_students_across_four_rooms_applies_one_id_per_room(): void
    {
        [$admin, $guest, $unit, $seniorDiscount] = $this->seedScenario();
        $seniorDiscount->update(['discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT]);

        $studentDiscount = Discount::create([
            'name' => 'Student Discount',
            'type' => 'percent',
            'value' => 10,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);

        $units = [$unit];
        for ($i = 2; $i <= 4; $i++) {
            $units[] = AccommodationUnit::create([
                'unit_number' => 'ROOM M' . $i,
                'unit_type' => 'room',
                'variant' => 'deluxe',
                'max_adults' => 4,
                'max_children' => 2,
                'max_occupancy' => 6,
                'price_per_night' => 2000,
                'price_per_hour' => 300,
                'is_available' => true,
            ]);
        }

        $checkIn = now('Asia/Manila')->addDays(35)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(36)->toDateString();

        $group = app(BookingService::class)->createGroup($units, [
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 4,
            'adults' => 4,
            'children' => 0,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'discount_claims' => [
                ['discount_id' => $seniorDiscount->id, 'holder_name' => 'Grandma', 'id_number' => 'OSCA-1', 'proof_path' => 'discount-proofs/g.jpg'],
                ['discount_id' => $studentDiscount->id, 'holder_name' => 'Student 1', 'id_number' => 'STU-1', 'proof_path' => 'discount-proofs/st1.jpg'],
                ['discount_id' => $studentDiscount->id, 'holder_name' => 'Student 2', 'id_number' => 'STU-2', 'proof_path' => 'discount-proofs/st2.jpg'],
            ],
        ]);

        $this->assertCount(4, $group);
        $this->assertCount(1, $group[0]->discountClaims);
        $this->assertCount(1, $group[1]->discountClaims);
        $this->assertCount(1, $group[2]->discountClaims);
        $this->assertCount(0, $group[3]->discountClaims); // Room #4 has NO discount

        foreach ($group as $b) {
            $b->payment->update(['status' => 'success']);
        }

        // Approve each of the 3 rooms' claims via approve-all endpoint
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($admin)
                ->post(route('bookings.discount-claims-approve-all', $group[$i]))
                ->assertRedirect();
        }

        $totalAfter = 0.0;
        $balanceAfter = 0.0;
        foreach ($group as $b) {
            $b->refresh();
            $p = $b->payment()->firstOrFail();
            $totalAfter += (float) $b->total_amount;
            $balanceAfter += (float) ($p->metadata['balance'] ?? 0);
        }

        // Room #1: -₱400, Room #2: -₱200, Room #3: -₱200, Room #4: ₱0 => Total = ₱7,200, Balance = ₱3,200
        $this->assertEquals(7200.0, round($totalAfter, 2));
        $this->assertEquals(3200.0, round($balanceAfter, 2));
    }

    public function test_shared_cottage_with_ten_guests_and_one_senior_id_uses_proportional_guest_share(): void
    {
        [$admin, $guest, , $seniorDiscount] = $this->seedScenario();
        $seniorDiscount->update([
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'cottage_proportional' => true,
        ]);

        $cottage = AccommodationUnit::create([
            'unit_number' => 'COTTAGE 01',
            'unit_type' => 'cottage',
            'variant' => 'normal',
            'max_adults' => 12,
            'max_children' => 4,
            'max_occupancy' => 15,
            'price_per_night' => 1500,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        $day = now('Asia/Manila')->addDays(40)->toDateString();
        $nextDay = now('Asia/Manila')->addDays(41)->toDateString();

        // Day-stay cottage: ₱1,500 for 10 guests with 1 Senior ID (20%)
        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $cottage,
            'check_in' => $day,
            'check_out' => $nextDay,
            'guests_count' => 10,
            'payment_method' => 'gcash',
            'payment_plan' => 'full', // must lock to 50% downpayment
            'discount_id' => $seniorDiscount->id,
            'discount_holder_name' => 'Lolo Ernesto',
            'discount_id_number' => 'OSCA-C01',
            'discount_proof_path' => 'discount-proofs/lolo-cottage.jpg',
            'discount_verification_status' => 'pending',
            'eligible_discount_guests' => 1,
        ]);

        $payment = $booking->payment()->firstOrFail();
        $this->assertEquals(1500.0, (float) $booking->total_amount);
        $this->assertSame('down', $payment->metadata['payment_plan'] ?? null);
        $this->assertEquals(750.0, (float) $payment->amount);

        $payment->update(['status' => 'success']);

        // Approve ID -> ₱1,500 / 10 guests = ₱150 share * 20% = ₱30.00 discount
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), ['decision' => 'approved'])
            ->assertRedirect();

        $booking->refresh();
        $payment->refresh();

        $this->assertEquals(30.0, (float) $booking->discount_amount);
        $this->assertEquals(1470.0, (float) $booking->total_amount);
        $this->assertEquals(720.0, (float) ($payment->metadata['balance'] ?? 0));
    }

    public function test_cottages_only_promo_on_room_plus_cottage_group_discounts_only_cottage_with_cap(): void
    {
        [, $guest, $room] = $this->seedScenario();

        $cottage = AccommodationUnit::create([
            'unit_number' => 'COTTAGE 02',
            'unit_type' => 'cottage',
            'variant' => 'deluxe',
            'max_adults' => 10,
            'max_children' => 4,
            'max_occupancy' => 14,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);

        $cottagePromo = Discount::create([
            'name' => 'Cottage Weekday Promo',
            'code' => 'COT15',
            'type' => 'percent',
            'value' => 15,
            'applies_to' => 'cottage',
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'max_discount_amount' => 200, // 15% of 2000 = 300, capped to 200
            'cottage_proportional' => false,
            'requires_id' => false,
            'is_active' => true,
        ]);

        $checkIn = now('Asia/Manila')->addDays(45)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(46)->toDateString();

        $group = app(BookingService::class)->createGroup([$room, $cottage], [
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 6,
            'adults' => 6,
            'children' => 0,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'discount_id' => $cottagePromo->id,
            'discount_code' => 'COT15',
        ]);

        // Room gets ₱0 discount; Cottage gets ₱200 (capped from ₱300)
        $this->assertEquals(0.0, (float) $group[0]->discount_amount);
        $this->assertEquals(2000.0, (float) $group[0]->total_amount);
        $this->assertEquals(200.0, (float) $group[1]->discount_amount);
        $this->assertEquals(1800.0, (float) $group[1]->total_amount);
        $summary = $group[0]->fresh()->financialSummary();
        $this->assertSame('pending', $summary['reservation_status']);
        $this->assertSame('unpaid', $summary['payment_status']);
        $this->assertSame(380000, $summary['financials']['booking_total_centavos']);
        $this->assertSame(0, $summary['financials']['verified_payments_centavos']);
        $this->assertSame(0, $summary['financials']['completed_refunds_centavos']);
        $this->assertSame(380000, $summary['financials']['remaining_balance_centavos']);
        $this->assertSame(0, $summary['financials']['overpayment_centavos']);
        $this->assertSame(20000, $summary['financials']['promotion_discount_centavos']);
        $this->assertSame(0, $summary['financials']['modification_fee_centavos'] + $summary['financials']['reschedule_fee_centavos']);
        $this->assertFalse($group[0]->refundRequests()->exists());
    }

    public function test_rooms_only_discount_is_not_applied_to_cottage_booking(): void
    {
        [, $guest] = $this->seedScenario();

        $cottage = AccommodationUnit::create([
            'unit_number' => 'COTTAGE 03',
            'unit_type' => 'cottage',
            'variant' => 'normal',
            'max_adults' => 10,
            'max_children' => 2,
            'max_occupancy' => 12,
            'price_per_night' => 1500,
            'price_per_hour' => 250,
            'is_available' => true,
        ]);

        $roomsOnly = Discount::create([
            'name' => 'Rooms Flash Sale',
            'type' => 'percent',
            'value' => 20,
            'applies_to' => 'room',
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'requires_id' => false,
            'is_active' => true,
        ]);

        $checkIn = now('Asia/Manila')->addDays(48)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(49)->toDateString();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guest->id,
            'unit' => $cottage,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 6,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'discount_id' => $roomsOnly->id,
        ]);

        $this->assertEquals(0.0, (float) $booking->discount_amount);
        $this->assertEquals(1500.0, (float) $booking->total_amount);
    }
}
