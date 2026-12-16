<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\BookingPriceBreakdown;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\SystemSetting;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinancialAuditabilityTest extends TestCase
{
    use RefreshDatabase;

    private function enableVatInclusive(): void
    {
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'vat_rate' => 12,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);
    }

    private function unit(string $name, int $rate, int $capacity = 2): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => $name,
            'unit_type' => 'room',
            'variant' => 'normal',
            'price_per_night' => $rate,
            'max_adults' => $capacity,
            'max_occupancy' => $capacity,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    private function guest(Booking $booking, string $first, string $last, int $age): BookingGuest
    {
        return $booking->guests()->create([
            'guest_index' => $booking->guests()->count() + 1,
            'first_name' => $first,
            'last_name' => $last,
            'age' => $age,
            'guest_category' => BookingGuest::categoryForAge($age),
        ]);
    }

    private function seniorDiscount(): Discount
    {
        return Discount::create([
            'name' => 'Senior Citizen Discount',
            'type' => 'percent',
            'value' => 20,
            'applies_to' => 'room',
            'requires_id' => true,
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'is_active' => true,
        ]);
    }

    public function test_partially_paid_reservation_preserves_original_snapshots_approval_history_adjustments_payments_and_ui_across_lifecycle(): void
    {
        Storage::fake('public');
        $this->enableVatInclusive();
        SystemSetting::set('down_payment_percent', '50');
        SystemSetting::set('reschedule_min_days_before', '3');
        SystemSetting::set('max_reschedules_per_booking', '5');
        SystemSetting::set('rescheduled_booking_refundable', '1');
        SystemSetting::set('reschedule_fee_percent', '0');
        SystemSetting::set('modification_fee_percent', '0');
        SystemSetting::set('cancellation_fee_percent', '0');
        SystemSetting::set('refund_admin_fee_percent', '0');

        $guestUser = User::factory()->create(['role' => 'tourist', 'name' => 'Maria Santos']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Front Desk Admin']);

        $room2 = $this->unit('ROOM 2', 1500, 2);
        $room4 = $this->unit('ROOM 4', 1500, 2);
        $senior = $this->seniorDiscount();

        $checkIn = now('Asia/Manila')->addDays(15)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(16)->toDateString();

        // 1. Create partially paid (50% deposit) 2-room reservation: ₱3,000.00 original total, ₱1,500.00 verified paid
        [$lead, $sibling] = app(BookingService::class)->createGroup([$room2, $room4], [
            'user_id' => $guestUser->id,
            'guests_count' => 2,
            'adults' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'check_in' => $checkIn,
            'check_out' => $checkOut,
        ]);

        // Verify original billing snapshots frozen in DB immediately on creation
        $lead->refresh();
        $sibling->refresh();
        $leadOrigSnap = $lead->policy_snapshot['original_billing_snapshot'] ?? null;
        $sibOrigSnap = $sibling->policy_snapshot['original_billing_snapshot'] ?? null;
        $this->assertIsArray($leadOrigSnap);
        $this->assertIsArray($sibOrigSnap);
        $this->assertSame(150000, $leadOrigSnap['total_centavos']);
        $this->assertSame(150000, $sibOrigSnap['total_centavos']);

        $origLeadBreakdownRow = DB::table('booking_price_breakdowns')
            ->where('booking_id', $lead->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first();
        $origSibBreakdownRow = DB::table('booking_price_breakdowns')
            ->where('booking_id', $sibling->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first();
        $this->assertNotNull($origLeadBreakdownRow);
        $this->assertNotNull($origSibBreakdownRow);
        $this->assertEquals(1500.00, (float) $origLeadBreakdownRow->line_total);
        $this->assertEquals(1500.00, (float) $origSibBreakdownRow->line_total);

        // Verify initial 50% deposit payment (₱750 + ₱750 = ₱1,500)
        $leadPay = $lead->payment()->firstOrFail();
        $sibPay = $sibling->payment()->firstOrFail();
        $leadPay->update([
            'status' => 'success',
            'transaction_id' => 'GCASH-INIT-1',
            'metadata' => array_replace($leadPay->metadata ?? [], [
                'guest_reference' => 'GCASH-INIT-1',
                'amount_collected' => 750.00,
                'payment_plan' => 'down',
            ]),
        ]);
        $sibPay->update([
            'status' => 'success',
            'transaction_id' => 'GCASH-INIT-2',
            'metadata' => array_replace($sibPay->metadata ?? [], [
                'guest_reference' => 'GCASH-INIT-2',
                'amount_collected' => 750.00,
                'payment_plan' => 'down',
            ]),
        ]);
        $lead->update(['status' => Booking::STATUS_PAID]);
        $sibling->update(['status' => Booking::STATUS_PAID]);

        $leadPayAttrsInitial = DB::table('payments')->where('id', $leadPay->id)->first();
        $sibPayAttrsInitial = DB::table('payments')->where('id', $sibPay->id)->first();

        // Add guests and submit Senior Citizen claim on Room 4
        $regularGuest = $this->guest($lead, 'Regular', 'Guest', 32);
        $seniorGuest = $this->guest($sibling, 'Lola', 'Maria', 68);
        $claim = $sibling->discountClaims()->create([
            'discount_id' => $senior->id,
            'discount_name' => $senior->name,
            'discount_value' => 20,
            'discount_applies_to' => 'room',
            'holder_name' => 'Lola Maria',
            'id_number' => 'OSCA-1001',
            'proof_path' => 'discount-proofs/osca-1001.jpg',
        ]);
        $seniorGuest->update(['booking_discount_claim_id' => $claim->id, 'discount_id' => $senior->id]);

        // 2. Approve Senior Citizen claim on Room 4 (1 night = ₱1,500 -> VAT exempt ₱160.71, statutory discount ₱267.86, Room 4 net ₱1,071.43, Group total ₱2,571.43)
        app(BookingService::class)->verifyDiscountClaim($claim, 'approved', 'OSCA ID verified', $admin, 150000);

        $claim->refresh();
        $this->assertSame(BookingDiscountClaim::STATUS_APPROVED, $claim->status);
        $this->assertSame($admin->id, (int) $claim->verified_by);
        $this->assertNotNull($claim->verified_at);
        $this->assertSame('discount-proofs/osca-1001.jpg', $claim->proof_path);
        $this->assertCount(1, $claim->verification_basis['approval_history'] ?? []);
        $this->assertSame('approved', $claim->verification_basis['approval_history'][0]['event']);
        $this->assertSame(26786, $claim->verification_basis['approval_history'][0]['computed_amount_centavos']);

        // Original snapshots & historical payment core fields untouched
        $this->assertSame($leadOrigSnap, $lead->fresh()->policy_snapshot['original_billing_snapshot']);
        $this->assertSame($sibOrigSnap, $sibling->fresh()->policy_snapshot['original_billing_snapshot']);
        $this->assertEquals($leadPayAttrsInitial->amount, DB::table('payments')->where('id', $leadPay->id)->value('amount'));
        $this->assertEquals($sibPayAttrsInitial->amount, DB::table('payments')->where('id', $sibPay->id)->value('amount'));
        $this->assertSame('success', DB::table('payments')->where('id', $leadPay->id)->value('status'));
        $this->assertSame('success', DB::table('payments')->where('id', $sibPay->id)->value('status'));
        $this->assertEquals(750.00, Payment::findOrFail($leadPay->id)->amountCollected());
        $this->assertEquals(750.00, Payment::findOrFail($sibPay->id)->amountCollected());
        $leadPayAttrsPostDiscount = DB::table('payments')->where('id', $leadPay->id)->first();
        $sibPayAttrsPostDiscount = DB::table('payments')->where('id', $sibPay->id)->first();

        $adjustmentsAfterDiscount = $lead->fresh()->financialSummary()['financials']['financial_adjustments'];
        $this->assertCount(1, $adjustmentsAfterDiscount);
        $this->assertSame('discount_verification', $adjustmentsAfterDiscount[0]['type']);
        $this->assertSame(300000, $adjustmentsAfterDiscount[0]['previous']['booking_total_centavos']);
        $this->assertSame(257143, $adjustmentsAfterDiscount[0]['updated']['booking_total_centavos']);

        // 3. Repeated Modification #1: Extend 1 -> 3 nights (requires additional deposit)
        Sanctum::actingAs($guestUser);
        $extendOut = now('Asia/Manila')->addDays(18)->toDateString();
        $extPayload = [
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => $extendOut,
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$regularGuest->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$seniorGuest->id, 'unit_id' => $room4->id],
            ],
        ];

        $extPreview = $this->postJson("/api/bookings/{$lead->id}/modify/preview", $extPayload)->assertOk();
        $extPreview->assertJsonPath('proposed.financials.accommodation_subtotal_centavos', 900000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 48214)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 80357)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 771429);

        $extCommit = $this->postJson("/api/bookings/{$lead->id}/modify", $extPayload + [
            'quote_token' => $extPreview->json('quote_token'),
        ])->assertAccepted()->assertJsonPath('status', 'awaiting_payment');

        $depositPay = Payment::findOrFail($extCommit->json('payment_id'));
        $depositAmountPesos = number_format((float) $depositPay->amount, 2, '.', '');
        $this->actingAs($guestUser, 'web')
            ->post(route('tourist.payments.upload-proof', $depositPay), [
                'from' => 'page',
                'amount_sent' => $depositAmountPesos,
                'reference_number' => '0123456789003',
                'proof_image' => UploadedFile::fake()->image('ext-deposit.jpg'),
            ])->assertSessionHasNoErrors();

        $this->actingAs($admin, 'web')
            ->post(route('payments.approve', $depositPay))
            ->assertSessionHas('success');

        $depositPayAttrsVerified = DB::table('payments')->where('id', $depositPay->id)->first();
        $this->assertSame('success', $depositPayAttrsVerified->status);

        // Verify extension committed + claim history now has 2 entries + original snapshots & payments preserved
        $lead->refresh();
        $sibling->refresh();
        $claim->refresh();
        $this->assertSame(3, (int) $lead->nights_count);
        $this->assertSame(3, (int) $sibling->nights_count);
        $this->assertCount(2, $claim->verification_basis['approval_history']);
        $this->assertSame('approved', $claim->verification_basis['approval_history'][0]['event']);
        $this->assertSame(26786, $claim->verification_basis['approval_history'][0]['computed_amount_centavos']);
        $this->assertSame('recalculated_by_modification', $claim->verification_basis['approval_history'][1]['event']);
        $this->assertSame(80357, $claim->verification_basis['approval_history'][1]['computed_amount_centavos']);
        $this->assertSame($admin->id, (int) $claim->verified_by);
        $this->assertSame('discount-proofs/osca-1001.jpg', $claim->proof_path);

        // 4. Repeated Modification #2: Shorten stay 3 -> 2 nights (no additional deposit required; commits immediately)
        Sanctum::actingAs($guestUser);
        $shortenOut = now('Asia/Manila')->addDays(17)->toDateString();
        $shortPayload = [
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => $shortenOut,
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$regularGuest->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$seniorGuest->id, 'unit_id' => $room4->id],
            ],
        ];
        $shortPreview = $this->postJson("/api/bookings/{$lead->id}/modify/preview", $shortPayload)->assertOk();
        // 2 nights: Room 2 = ₱3,000 + Room 4 = ₱3,000 -> VAT exempt = ₱321.43, Senior 20% = ₱535.71, Total = ₱5,142.86
        $shortPreview->assertJsonPath('proposed.financials.accommodation_subtotal_centavos', 600000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 32143)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 53571)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 514286);

        $this->postJson("/api/bookings/{$lead->id}/modify", $shortPayload + [
            'quote_token' => $shortPreview->json('quote_token'),
        ])->assertOk()->assertJsonPath('status', 'committed');

        $claim->refresh();
        $this->assertCount(3, $claim->verification_basis['approval_history']);
        $this->assertSame(53571, $claim->verification_basis['approval_history'][2]['computed_amount_centavos']);

        // 5. Repeated Modification #3: Reschedule 2 nights forward by 2 days (same duration -> reschedule adjustment)
        $reschedIn = now('Asia/Manila')->addDays(17)->toDateString();
        $reschedOut = now('Asia/Manila')->addDays(19)->toDateString();
        $reschedPayload = [
            'reschedule_check_in' => $reschedIn,
            'reschedule_check_out' => $reschedOut,
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$regularGuest->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$seniorGuest->id, 'unit_id' => $room4->id],
            ],
        ];
        $reschedPreview = $this->postJson("/api/bookings/{$lead->id}/modify/preview", $reschedPayload)->assertOk();
        $this->postJson("/api/bookings/{$lead->id}/modify", $reschedPayload + [
            'quote_token' => $reschedPreview->json('quote_token'),
        ])->assertOk()->assertJsonPath('status', 'committed');

        // 6. Verify ACTUAL DB rows before cancellation
        $lead->refresh();
        $sibling->refresh();
        $this->assertSame($leadOrigSnap, $lead->policy_snapshot['original_billing_snapshot']);
        $this->assertSame($sibOrigSnap, $sibling->policy_snapshot['original_billing_snapshot']);
        $this->assertEquals($origLeadBreakdownRow, DB::table('booking_price_breakdowns')
            ->where('booking_id', $lead->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first());
        $this->assertEquals($origSibBreakdownRow, DB::table('booking_price_breakdowns')
            ->where('booking_id', $sibling->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first());

        // Historical payments completely untouched in DB across all repeated modifications
        $this->assertEquals($leadPayAttrsPostDiscount, DB::table('payments')->where('id', $leadPay->id)->first());
        $this->assertEquals($sibPayAttrsPostDiscount, DB::table('payments')->where('id', $sibPay->id)->first());
        $this->assertEquals($depositPayAttrsVerified, DB::table('payments')->where('id', $depositPay->id)->first());

        // Itemized financial adjustments sequence in DB & summary
        $fin = $lead->financialSummary()['financials'];
        $this->assertSame(300000, $fin['original_booking_total_centavos']);
        $this->assertSame(514286, $fin['booking_total_centavos']);
        $this->assertCount(3, $fin['payment_transactions']);
        $this->assertSame(['discount_verification', 'extension', 'shortened_stay', 'reschedule'], array_column($fin['financial_adjustments'], 'type'));
        $this->assertGreaterThanOrEqual(4, AuditLog::where('action', 'like', 'financial_adjustment_%')->count());

        // 7. Verify CONSISTENT DISPLAY across Tourist, Admin, and Printable/PDF Receipts
        $this->actingAs($guestUser, 'web')
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Original Booking Total')
            ->assertSee('3,000.00')
            ->assertSee('5,142.86')
            ->assertSee('Financial Adjustments')
            ->assertSee('Payment Transactions')
            ->assertSee('0123456789003');

        $this->actingAs($guestUser, 'web')
            ->get(route('tourist.bookings.receipt', $lead))
            ->assertOk()
            ->assertSee('Original Booking Total')
            ->assertSee('3,000.00')
            ->assertSee('5,142.86')
            ->assertSee('Financial Adjustments')
            ->assertSee('Payment Transactions')
            ->assertSee('0123456789003');

        $this->actingAs($admin, 'web')
            ->get(route('payments.show', $depositPay))
            ->assertOk()
            ->assertSee('Original Booking Total')
            ->assertSee('3,000.00')
            ->assertSee('5,142.86')
            ->assertSee('Itemized Financial Adjustments')
            ->assertSee('Individual Payment Transactions')
            ->assertSee('0123456789003');

        Sanctum::actingAs($admin);
        $this->getJson("/api/bookings/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('financials.original_booking_total_centavos', 300000)
            ->assertJsonPath('financials.booking_total_centavos', 514286)
            ->assertJsonCount(4, 'financials.financial_adjustments')
            ->assertJsonCount(3, 'financials.payment_transactions');

        $pdfResponse = $this->actingAs($guestUser, 'web')->get("/api/bookings/{$lead->id}/receipt");
        $pdfResponse->assertOk();

        // 8. Cancellation & Refund: preserves original snapshot, appends cancellation adjustment, keeps all historical payments intact
        app(BookingService::class)->cancel($lead->fresh(), 'Guest plans changed');

        $lead->refresh();
        $finAfterCancel = $lead->financialSummary()['financials'];
        $this->assertSame(300000, $finAfterCancel['original_booking_total_centavos']);
        $this->assertSame(
            ['discount_verification', 'extension', 'shortened_stay', 'reschedule', 'cancellation'],
            array_column($finAfterCancel['financial_adjustments'], 'type')
        );
        $this->assertSame($leadOrigSnap, $lead->policy_snapshot['original_billing_snapshot']);

        $refundReq = RefundRequest::where('booking_id', $lead->id)->firstOrFail();
        $expectedPaidPesos = round($fin['verified_payments_centavos'] / 100, 2);
        $this->assertEquals($expectedPaidPesos, (float) $refundReq->refund_amount);

        // Approve & mark refund completed
        $this->actingAs($admin, 'web')
            ->post(route('refunds.approve', $refundReq))
            ->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')
            ->post(route('refunds.mark-refunded', $refundReq), ['payout_reference' => 'REFUND-PARTIAL-01'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RefundRequest::STATUS_REFUNDED, $refundReq->fresh()->status);
        $this->assertSame($fin['verified_payments_centavos'], $lead->fresh()->financialSummary()['financials']['completed_refunds_centavos']);
        $this->assertSame(0, $lead->fresh()->financialSummary()['financials']['overpayment_centavos']);
        // Original payment rows still exist (never deleted) and amounts untouched
        $this->assertSame(3, Payment::whereIn('id', [$leadPay->id, $sibPay->id, $depositPay->id])->count());
        $this->assertEquals(750.00, (float) Payment::findOrFail($leadPay->id)->amount);
        $this->assertEquals(750.00, (float) Payment::findOrFail($sibPay->id)->amount);
        $this->assertEquals((float) $depositPayAttrsVerified->amount, (float) Payment::findOrFail($depositPay->id)->amount);
    }

    public function test_fully_paid_reservation_extension_shortened_stay_overpayment_refund_reschedule_and_cancellation(): void
    {
        Storage::fake('public');
        $this->enableVatInclusive();
        SystemSetting::set('reschedule_min_days_before', '3');
        SystemSetting::set('max_reschedules_per_booking', '5');
        SystemSetting::set('rescheduled_booking_refundable', '1');
        SystemSetting::set('reschedule_fee_percent', '0');
        SystemSetting::set('modification_fee_percent', '0');
        SystemSetting::set('cancellation_fee_percent', '0');
        SystemSetting::set('refund_admin_fee_percent', '0');

        $guestUser = User::factory()->create(['role' => 'tourist', 'name' => 'Carlos Reyes']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Resort Admin']);
        $room = $this->unit('ROOM 10', 2000, 2);

        $checkIn = now('Asia/Manila')->addDays(15)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(17)->toDateString(); // 2 nights = ₱4,000.00

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guestUser->id,
            'unit' => $room,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests_count' => 1,
            'adults' => 1,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
        ]);
        $origPay = $booking->payment()->firstOrFail();
        $origPay->update([
            'status' => 'success',
            'transaction_id' => 'GCASH-FULL-1',
            'metadata' => array_replace($origPay->metadata ?? [], [
                'guest_reference' => 'GCASH-FULL-1',
                'amount_collected' => 4000.00,
                'payment_plan' => 'full',
            ]),
        ]);
        $booking->update(['status' => Booking::STATUS_PAID]);
        $guestRow = $this->guest($booking, 'Carlos', 'Reyes', 35);

        $origSnap = $booking->fresh()->policy_snapshot['original_billing_snapshot'];
        $this->assertSame(400000, $origSnap['total_centavos']);
        $origPayBefore = DB::table('payments')->where('id', $origPay->id)->first();

        // 1. Extend 2 -> 3 nights (total becomes ₱6,000.00 -> requires ₱2,000.00 additional payment)
        Sanctum::actingAs($guestUser);
        $extPayload = [
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => now('Asia/Manila')->addDays(18)->toDateString(),
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [['guest_key' => 'guest:'.$guestRow->id, 'unit_id' => $room->id]],
        ];
        $extPreview = $this->postJson("/api/bookings/{$booking->id}/modify/preview", $extPayload)->assertOk();
        $extPreview->assertJsonPath('proposed.financials.booking_total_centavos', 600000)
            ->assertJsonPath('proposed.financials.additional_deposit_centavos', 200000);

        $extCommit = $this->postJson("/api/bookings/{$booking->id}/modify", $extPayload + [
            'quote_token' => $extPreview->json('quote_token'),
        ])->assertAccepted()->assertJsonPath('status', 'awaiting_payment');

        $addPay = Payment::findOrFail($extCommit->json('payment_id'));
        $this->actingAs($guestUser, 'web')
            ->post(route('tourist.payments.upload-proof', $addPay), [
                'from' => 'page',
                'amount_sent' => '2000.00',
                'reference_number' => '0123456789009',
                'proof_image' => UploadedFile::fake()->image('full-ext.jpg'),
            ])->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')->post(route('payments.approve', $addPay))->assertSessionHas('success');

        $addPayBefore = DB::table('payments')->where('id', $addPay->id)->first();
        $this->assertEquals($origPayBefore, DB::table('payments')->where('id', $origPay->id)->first());
        $this->assertSame(600000, $booking->fresh()->financialSummary()['financials']['verified_payments_centavos']);

        // 2. Shorten 3 -> 1 night (total drops to ₱2,000.00 -> ₱4,000.00 overpayment!)
        Sanctum::actingAs($guestUser);
        $shortPayload = [
            'reschedule_check_in' => $checkIn,
            'reschedule_check_out' => now('Asia/Manila')->addDays(16)->toDateString(),
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [['guest_key' => 'guest:'.$guestRow->id, 'unit_id' => $room->id]],
        ];
        $shortPreview = $this->postJson("/api/bookings/{$booking->id}/modify/preview", $shortPayload)->assertOk();
        $shortPreview->assertJsonPath('proposed.financials.booking_total_centavos', 200000)
            ->assertJsonPath('proposed.financials.overpayment_centavos', 400000);

        $this->postJson("/api/bookings/{$booking->id}/modify", $shortPayload + [
            'quote_token' => $shortPreview->json('quote_token'),
        ])->assertOk()->assertJsonPath('status', 'committed');

        $afterShort = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(400000, $afterShort['original_booking_total_centavos']);
        $this->assertSame(200000, $afterShort['booking_total_centavos']);
        $this->assertSame(600000, $afterShort['verified_payments_centavos']);
        $this->assertSame(400000, $afterShort['overpayment_centavos']);
        $this->assertSame(['extension', 'shortened_stay'], array_column($afterShort['financial_adjustments'], 'type'));
        $this->assertEquals($origPayBefore, DB::table('payments')->where('id', $origPay->id)->first());
        $this->assertEquals($addPayBefore, DB::table('payments')->where('id', $addPay->id)->first());

        // Request and complete overpayment refund (₱4,000.00)
        $this->actingAs($guestUser, 'web')
            ->post(route('tourist.bookings.refund', $booking), [
                'refund_method' => 'gcash',
                'recipient_name' => 'Carlos Reyes',
                'recipient_account' => '09171234567',
            ])->assertSessionHasNoErrors();

        $overpayRefund = RefundRequest::where('booking_id', $booking->id)->firstOrFail();
        $this->assertEquals(4000.00, (float) $overpayRefund->refund_amount);
        $this->actingAs($admin, 'web')->post(route('refunds.approve', $overpayRefund))->assertSessionHasNoErrors();
        $this->actingAs($admin, 'web')
            ->post(route('refunds.mark-refunded', $overpayRefund), ['payout_reference' => 'OVERPAY-REF-01'])
            ->assertSessionHasNoErrors();

        $afterRefund = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(400000, $afterRefund['completed_refunds_centavos']);
        $this->assertSame(200000, $afterRefund['net_payments_centavos']);
        $this->assertSame(0, $afterRefund['overpayment_centavos']);
        $this->assertSame(0, $afterRefund['remaining_balance_centavos']);

        // 3. Reschedule 1 night forward, then cancel & verify remaining ₱2,000 refund request + original snapshot preserved
        Sanctum::actingAs($guestUser);
        $reschedPayload = [
            'reschedule_check_in' => now('Asia/Manila')->addDays(20)->toDateString(),
            'reschedule_check_out' => now('Asia/Manila')->addDays(21)->toDateString(),
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [['guest_key' => 'guest:'.$guestRow->id, 'unit_id' => $room->id]],
        ];
        $reschedPreview = $this->postJson("/api/bookings/{$booking->id}/modify/preview", $reschedPayload)->assertOk();
        $this->postJson("/api/bookings/{$booking->id}/modify", $reschedPayload + [
            'quote_token' => $reschedPreview->json('quote_token'),
        ])->assertOk()->assertJsonPath('status', 'committed');

        app(BookingService::class)->cancel($booking->fresh(), 'Unable to travel');

        $finalFin = $booking->fresh()->financialSummary()['financials'];
        $this->assertSame(400000, $finalFin['original_booking_total_centavos']);
        $this->assertSame(['extension', 'shortened_stay', 'reschedule', 'cancellation'], array_column($finalFin['financial_adjustments'], 'type'));
        $this->assertSame($origSnap, $booking->fresh()->policy_snapshot['original_billing_snapshot']);
        $cancelRefund = RefundRequest::where('booking_id', $booking->id)->where('id', '!=', $overpayRefund->id)->firstOrFail();
        $this->assertEquals(2000.00, (float) $cancelRefund->refund_amount);
    }

    public function test_explicit_billing_correction_records_adjustment_without_overwriting_original_snapshot_or_payments(): void
    {
        $this->enableVatInclusive();
        $guestUser = User::factory()->create(['role' => 'tourist', 'name' => 'Elena Cruz']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Finance Admin']);
        $room = $this->unit('ROOM 7', 1500, 2);
        $senior = $this->seniorDiscount();

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guestUser->id,
            'unit' => $room,
            'check_in' => now('Asia/Manila')->addDays(12)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(14)->toDateString(), // 2 nights = ₱3,000.00
            'guests_count' => 1,
            'adults' => 1,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
        ]);

        $payment = $booking->payment()->firstOrFail();
        $payment->update([
            'status' => 'success',
            'transaction_id' => 'GCASH-CORR-1',
            'metadata' => array_replace($payment->metadata ?? [], [
                'guest_reference' => 'GCASH-CORR-1',
                'amount_collected' => 1500.00,
                'payment_plan' => 'down',
            ]),
        ]);
        $booking->update(['status' => Booking::STATUS_PAID]);

        $origSnap = $booking->fresh()->policy_snapshot['original_billing_snapshot'];
        $this->assertSame(300000, $origSnap['total_centavos']);
        $origBreakdownBefore = DB::table('booking_price_breakdowns')
            ->where('booking_id', $booking->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first();
        $paymentBefore = DB::table('payments')->where('id', $payment->id)->first();

        // Approve Senior Citizen claim (2 nights = ₱3,000 -> VAT exempt ₱321.43, statutory discount ₱535.71, total ₱2,142.86)
        $seniorGuest = $this->guest($booking, 'Elena', 'Cruz', 65);
        $claim = $booking->discountClaims()->create([
            'discount_id' => $senior->id,
            'discount_name' => $senior->name,
            'discount_value' => 20,
            'discount_applies_to' => 'room',
            'holder_name' => 'Elena Cruz',
            'id_number' => 'OSCA-7777',
            'proof_path' => 'discount-proofs/osca-7777.jpg',
        ]);
        $seniorGuest->update(['booking_discount_claim_id' => $claim->id, 'discount_id' => $senior->id]);
        app(BookingService::class)->verifyDiscountClaim($claim, 'approved', 'Verified Senior ID', $admin, 300000);

        // Simulate previously incorrect billing stored on the booking (e.g., old bug charged wrong discount ₱600 and total ₱2,400 without VAT exemption)
        DB::table('bookings')->where('id', $booking->id)->update([
            'discount_amount' => 600.00,
            'total_amount' => 2400.00,
            'taxable_amount' => 2142.86,
            'tax_amount' => 257.14,
            'policy_snapshot' => json_encode(array_replace($booking->fresh()->policy_snapshot ?? [], [
                'statutory_discount_centavos' => 60000,
                'tax_exemption_centavos' => 0,
                'vat_exempt_sales_centavos' => 0,
            ])),
        ]);
        $paymentBeforeCorrection = DB::table('payments')->where('id', $payment->id)->first();

        // Run explicit billing correction
        app(BookingService::class)->correctBilling(
            $booking->fresh(),
            'Corrected Senior Citizen VAT exemption and 20% statutory discount per RA 9994',
            $admin
        );

        $corrected = $booking->fresh();
        $fin = $corrected->financialSummary()['financials'];

        // 1. Original snapshot & original_booking breakdown row are UNTOUCHED in DB
        $this->assertSame($origSnap, $corrected->policy_snapshot['original_billing_snapshot']);
        $this->assertEquals($origBreakdownBefore, DB::table('booking_price_breakdowns')
            ->where('booking_id', $booking->id)
            ->where('source_type', 'original_booking')
            ->where('item_category', 'accommodation')
            ->first());

        // 2. Historical payment row is 100% UNTOUCHED in DB by explicit billing correction
        $this->assertEquals($paymentBeforeCorrection, DB::table('payments')->where('id', $payment->id)->first());
        $this->assertEquals($paymentBefore->amount, DB::table('payments')->where('id', $payment->id)->value('amount'));
        $this->assertEquals(1500.00, Payment::findOrFail($payment->id)->amountCollected());

        // 3. Corrected billing values are accurate
        $this->assertSame(300000, $fin['original_booking_total_centavos']);
        $this->assertSame(32143, $fin['tax_exemption_centavos']);
        $this->assertSame(53571, $fin['statutory_discount_centavos']);
        $this->assertSame(214286, $fin['booking_total_centavos']);
        $this->assertSame(150000, $fin['verified_payments_centavos']);
        $this->assertSame(64286, $fin['remaining_balance_centavos']);

        // 4. Explicit billing_correction adjustment recorded with previous (₱2,400.00) -> updated (₱2,142.86) and reason
        $correctionAdj = collect($fin['financial_adjustments'])->last();
        $this->assertSame('billing_correction', $correctionAdj['type']);
        $this->assertSame('Corrected Senior Citizen VAT exemption and 20% statutory discount per RA 9994', $correctionAdj['reason']);
        $this->assertSame($admin->id, $correctionAdj['actor_id']);
        $this->assertSame(240000, $correctionAdj['previous']['booking_total_centavos']);
        $this->assertSame(214286, $correctionAdj['updated']['booking_total_centavos']);
        $this->assertSame(-25714, $correctionAdj['delta_centavos']);

        // 5. Claim approval history preserved initial approval and appended billing_correction entry
        $claim->refresh();
        $this->assertCount(2, $claim->verification_basis['approval_history']);
        $this->assertSame('approved', $claim->verification_basis['approval_history'][0]['event']);
        $this->assertSame('billing_correction', $claim->verification_basis['approval_history'][1]['event']);

        // 6. AuditLog entry created
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'financial_adjustment_billing_correction',
            'model_id' => $booking->id,
        ]);

        // 7. Tourist, Admin Payment Detail, and Printable Receipt all show the correction & original total consistently
        $this->actingAs($guestUser, 'web')
            ->get(route('tourist.bookings.receipt', $corrected))
            ->assertOk()
            ->assertSee('Original Booking Total')
            ->assertSee('3,000.00')
            ->assertSee('2,142.86')
            ->assertSee('Explicit billing correction')
            ->assertSee('GCASH-CORR-1');

        $this->actingAs($admin, 'web')
            ->get(route('payments.show', $payment))
            ->assertOk()
            ->assertSee('Original Booking Total')
            ->assertSee('3,000.00')
            ->assertSee('2,142.86')
            ->assertSee('Explicit billing correction')
            ->assertSee('GCASH-CORR-1');
    }
}
