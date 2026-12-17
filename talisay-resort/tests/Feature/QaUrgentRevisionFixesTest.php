<?php

namespace Tests\Feature;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingChangeQuote;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Discount;
use App\Models\HousekeepingTask;
use App\Models\Payment;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\CancellationRequestService;
use App\Services\HousekeepingService;
use App\Services\Pricing\BookingFinancials;
use App\Support\HousekeepingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QaUrgentRevisionFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }

    private function makeTourist(): User
    {
        return User::factory()->create([
            'role' => 'tourist',
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }

    private function makeUnit(array $overrides = []): AccommodationUnit
    {
        return AccommodationUnit::create(array_merge([
            'unit_number' => 'ROOM ' . rand(10, 99),
            'unit_type' => 'room',
            'variant' => 'Normal Room',
            'max_occupancy' => 4,
            'price_per_night' => 1500,
            'price_per_hour' => 200,
            'is_available' => true,
            'housekeeping_status' => HousekeepingStatus::CLEAN,
        ], $overrides));
    }

    private function configureVatInclusive(): void
    {
        app(\App\Services\Tax\TaxConfigurationService::class)->save([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'vat_rate' => 12.00,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);
    }

    /**
     * QA-08: Prevent duplicate external payment references (intra-booking & cross-booking)
     * and preserve initial payment amount/reference metadata during balance collections.
     */
    public function test_qa08_blocks_intra_and_cross_booking_duplicate_payment_references_and_preserves_history(): void
    {
        $admin = $this->makeAdmin();
        $guest = $this->makeTourist();
        $unitA = $this->makeUnit(['unit_number' => 'ROOM 11', 'price_per_night' => 1500]);
        $unitB = $this->makeUnit(['unit_number' => 'ROOM 12', 'price_per_night' => 1500]);

        $bookingA = app(BookingService::class)->createRegular([
            'unit' => $unitA,
            'user_id' => $guest->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'booking_source' => 'online',
        ]);

        // Initial deposit payment submitted with reference 0123456789111
        $bookingA->payment->update([
            'status' => 'success',
            'transaction_id' => '0123456789111',
            'metadata' => array_replace($bookingA->payment->metadata ?? [], [
                'guest_reference' => '0123456789111',
                'amount_collected' => 750.00,
            ]),
        ]);
        $bookingA->update(['status' => Booking::STATUS_PAID]);

        // 1. Intra-booking reuse of the SAME reference must be rejected
        try {
            app(BookingService::class)->collectBalance($bookingA->payment->fresh(), 750.00, 'gcash', '0123456789111', $admin);
            $this->fail('Expected duplicate intra-booking payment reference to throw.');
        } catch (InvalidBookingTransitionException $e) {
            $this->assertStringContainsString('already been recorded', $e->getMessage());
        }

        // 2. Cross-booking reuse on Booking B must ALSO be rejected
        $bookingB = app(BookingService::class)->createRegular([
            'unit' => $unitB,
            'user_id' => $guest->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'cash_on_arrival',
            'payment_plan' => 'full',
            'booking_source' => 'online',
        ]);

        try {
            app(BookingService::class)->collectCashPayment($bookingB->payment->fresh(), 1500.00, '0123456789111', null, $admin, true);
            $this->fail('Expected cross-booking duplicate payment reference to throw.');
        } catch (InvalidBookingTransitionException $e) {
            $this->assertStringContainsString('already been recorded', $e->getMessage());
        }

        // 3. Distinct balance reference succeeds AND preserves initial amount & transaction_id (also verifies QA-13)
        app(BookingService::class)->collectBalance($bookingA->payment->fresh(), 750.00, 'gcash', '0123456789222', $admin);
        $freshPay = $bookingA->payment->fresh();
        $this->assertSame('0123456789111', $freshPay->transaction_id);
        $this->assertEquals(750.00, (float) ($freshPay->metadata['initial_amount'] ?? 0));
        $this->assertEquals(1500.00, (float) $freshPay->amount);

        // QA-13: BookingFinancials & printable tourist receipt both itemize initial AND balance payment references
        $fin = app(BookingFinancials::class)->forBooking($bookingA->fresh());
        $txList = $fin['financials']['payment_transactions'] ?? [];
        $refs = collect($txList)->pluck('reference')->all();
        $this->assertContains('0123456789111', $refs);
        $this->assertContains('0123456789222', $refs);
        $this->assertCount(2, $txList);

        $this->actingAs($guest)
            ->get(route('tourist.bookings.receipt', $bookingA))
            ->assertOk()
            ->assertSee('0123456789111')
            ->assertSee('0123456789222');
    }

    /**
     * QA-19: Multiple distinct approved statutory claimants on a shared cottage sum cleanly
     * without overwriting one another (₱2,500 cottage, 4 guests -> ₱625 PWD + ₱625 Senior = ₱2,142.86).
     */
    public function test_qa19_shared_cottage_multiple_distinct_statutory_claimants_sum_without_overwriting(): void
    {
        $this->configureVatInclusive();
        $admin = $this->makeAdmin();
        $guest = $this->makeTourist();
        $cottage = $this->makeUnit([
            'unit_number' => 'COTTAGE 2',
            'unit_type' => 'cottage',
            'variant' => 'Family Cottage',
            'max_occupancy' => 8,
            'price_per_night' => 2500.00,
        ]);

        $senior = Discount::create([
            'name' => 'Senior Citizen Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);
        $pwd = Discount::create([
            'name' => 'PWD Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);

        $booking = app(BookingService::class)->createRegular([
            'unit' => $cottage,
            'user_id' => $guest->id,
            'check_in' => now()->addDays(7)->toDateString(),
            'check_out' => now()->addDays(8)->toDateString(),
            'guests_count' => 4,
            'payment_method' => 'cash',
            'payment_plan' => 'full',
            'discount_claims' => [
                ['discount_id' => $pwd->id, 'holder_name' => 'Guest PWD', 'id_number' => 'PWD-001', 'guest_index' => 1],
                ['discount_id' => $senior->id, 'holder_name' => 'Guest Senior', 'id_number' => 'OSCA-002', 'guest_index' => 2],
            ],
            'guest_manifest' => [
                ['guest_index' => 1, 'is_primary' => true, 'first_name' => 'Guest', 'last_name' => 'PWD', 'age' => 40, 'discount_id' => $pwd->id],
                ['guest_index' => 2, 'is_primary' => false, 'first_name' => 'Guest', 'last_name' => 'Senior', 'age' => 68, 'discount_id' => $senior->id],
                ['guest_index' => 3, 'is_primary' => false, 'first_name' => 'Regular', 'last_name' => 'Adult', 'age' => 30],
                ['guest_index' => 4, 'is_primary' => false, 'first_name' => 'Infant', 'last_name' => 'Child', 'age' => 2],
            ],
        ]);

        $claims = $booking->discountClaims()->orderBy('id')->get();
        $this->assertCount(2, $claims);

        // Approve PWD (1/4 share = ₱625.00) -> VAT exempt ₱66.96, Statutory ₱111.61, Total ₱2,321.43
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claims[0]]), [
                'decision' => 'approved',
                'qualifying_amount_centavos' => 62500,
                'note' => '1/4 mixed cottage PWD share',
            ])
            ->assertOk()
            ->assertJsonPath('financials.booking_total_centavos', 232143);

        // Approve Senior (2nd distinct guest, 1/4 share = ₱625.00) -> Total sums cleanly to ₱2,142.86
        // Each ₱625 share: VAT exempt ₱66.96 + Statutory 20% ₱111.61 = ₱178.57 -> 2 shares = ₱133.92 + ₱223.22 = ₱357.14 savings -> ₱2,142.86
        $this->actingAs($admin)
            ->postJson(route('bookings.discount-claim-verify', [$booking, $claims[1]]), [
                'decision' => 'approved',
                'qualifying_amount_centavos' => 62500,
                'note' => '1/4 mixed cottage Senior share',
            ])
            ->assertOk()
            ->assertJsonPath('financials.tax_exemption_centavos', 13392)
            ->assertJsonPath('financials.statutory_discount_centavos', 22322)
            ->assertJsonPath('financials.booking_total_centavos', 214286);

        // Neither approved claim was overwritten/zeroed out!
        $this->assertGreaterThan(0, (float) $claims[0]->fresh()->computed_amount);
        $this->assertGreaterThan(0, (float) $claims[1]->fresh()->computed_amount);
    }

    /**
     * QA-09: Multi-unit group booking with fractional commercial promo reconciles deposit to exact centavo.
     */
    public function test_qa09_group_booking_deposit_reconciles_to_exact_centavo_with_fractional_promo(): void
    {
        $guest = $this->makeTourist();
        $room = $this->makeUnit(['unit_number' => 'ROOM 2', 'unit_type' => 'room', 'price_per_night' => 1500.00]);
        $cottage = $this->makeUnit(['unit_number' => 'COTTAGE 2', 'unit_type' => 'cottage', 'price_per_night' => 2500.00]);

        $promo = Discount::create([
            'name' => 'Barkada Promo',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10.01,
            'applies_to' => 'all',
            'scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'requires_id' => false,
            'is_active' => true,
        ]);

        $group = app(BookingService::class)->createGroup(
            [$room, $cottage],
            [
                'check_in' => now()->addDays(10)->toDateString(),
                'check_out' => now()->addDays(11)->toDateString(),
                'guests_count' => 4,
                'adults' => 4,
                'children' => 0,
                'user_id' => $guest->id,
                'payment_method' => 'gcash',
                'payment_plan' => 'down',
                'discount_id' => $promo->id,
                'booking_source' => 'online',
            ]
        );

        $groupTotal = round(collect($group)->sum(fn (Booking $b) => (float) $b->total_amount), 2);
        $groupDeposit = round(collect($group)->sum(fn (Booking $b) => (float) ($b->payment?->amount ?? 0)), 2);

        $this->assertEquals(3599.60, $groupTotal);
        $this->assertEquals(1799.80, $groupDeposit); // Previously drifted to 1799.81 (+1¢)
    }

    /**
     * QA-18: Block cancellation requests while a pending modification deposit awaits verification.
     */
    public function test_qa18_blocks_cancellation_request_while_modification_deposit_is_pending(): void
    {
        $guest = $this->makeTourist();
        $unit = $this->makeUnit(['unit_number' => 'ROOM 18', 'price_per_night' => 1500]);
        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $guest->id,
            'check_in' => now()->addDays(12)->toDateString(),
            'check_out' => now()->addDays(13)->toDateString(),
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'status' => Booking::STATUS_PAID,
        ]);
        $booking->payment->update(['status' => 'success']);

        $modPayment = Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1500.00,
            'gateway' => 'gcash',
            'status' => 'pending',
            'metadata' => ['payment_purpose' => 'modification_deposit'],
        ]);

        BookingChangeQuote::create([
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'token_hash' => hash('sha256', 'qa18-token'),
            'selection' => ['check_out' => now()->addDays(14)->toDateString()],
            'plan_hash' => hash('sha256', 'test-plan'),
            'result' => ['status' => 'awaiting_payment', 'payment_id' => $modPayment->id],
            'deposit_payment_id' => $modPayment->id,
            'expires_at' => now()->addHours(2),
        ]);

        $this->expectException(InvalidBookingTransitionException::class);
        $this->expectExceptionMessage('modification deposit for this reservation is awaiting verification');

        app(CancellationRequestService::class)->submit($booking->fresh(), $guest, 'Change of plans', []);
    }

    /**
     * QA-11 & QA-14: Block unpaid checkout without override, block dirty-room check-in without override,
     * show Housekeeping in Admin sidebar, and accurately compute Housekeeping available_units.
     */
    public function test_qa11_and_qa14_enforce_unpaid_checkout_dirty_checkin_and_housekeeping_visibility(): void
    {
        $admin = $this->makeAdmin();
        $guest = $this->makeTourist();
        $dirtyUnit = $this->makeUnit([
            'unit_number' => 'ROOM 21',
            'price_per_night' => 1500,
            'housekeeping_status' => HousekeepingStatus::DIRTY,
        ]);
        $cleanUnit = $this->makeUnit([
            'unit_number' => 'ROOM 22',
            'price_per_night' => 1500,
            'housekeeping_status' => HousekeepingStatus::CLEAN,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', 'Asia/Manila'));

        $booking = app(BookingService::class)->createRegular([
            'unit' => $dirtyUnit,
            'user_id' => $guest->id,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-21',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'booking_source' => 'online',
        ]);
        app(BookingService::class)->approvePayment($booking->payment);

        // QA-14: Dirty room check-in blocked without override
        try {
            app(BookingService::class)->changeStatus($booking->fresh(), Booking::STATUS_CHECKED_IN);
            $this->fail('Expected dirty room check-in to be blocked.');
        } catch (InvalidBookingTransitionException $e) {
            $this->assertStringContainsString('housekeeping cleaning or inspection', $e->getMessage());
        }

        // QA-14: Supervisor override with reason succeeds & logs to policy_snapshot
        $checkedIn = app(BookingService::class)->changeStatus($booking->fresh(), Booking::STATUS_CHECKED_IN, [
            'allow_dirty_checkin' => true,
            'override_reason' => 'Visually inspected by duty manager',
        ]);
        $this->assertSame(Booking::STATUS_CHECKED_IN, $checkedIn->status);
        $this->assertSame('Visually inspected by duty manager', $checkedIn->policy_snapshot['dirty_checkin_override']['reason'] ?? null);

        // QA-14: Housekeeping dashboard stats exclude occupied and dirty units from available_units
        $stats = app(HousekeepingService::class)->dashboardStats($admin);
        $this->assertSame(2, $stats['total_units']);
        $this->assertSame(1, $stats['available_units']); // Only cleanUnit is ready to sell
        $this->assertSame(1, $stats['occupied_units']);

        // QA-14: Admin sidebar displays Housekeeping link and /housekeeping filters by unit & excludes approved from Open tasks
        HousekeepingTask::create([
            'task_code' => 'HK-DONE-1',
            'title' => 'Approved Turnover',
            'accommodation_unit_id' => $cleanUnit->id,
            'status' => 'approved',
            'priority' => 'normal',
            'created_by' => $admin->id,
        ]);
        $this->actingAs($admin)
            ->get(route('housekeeping.index'))
            ->assertOk()
            ->assertSee('Housekeeping')
            ->assertDontSee('HK-DONE-1');

        // QA-11: Unpaid checkout (₱750 remaining balance) blocked without override
        try {
            app(BookingService::class)->changeStatus($checkedIn->fresh(), Booking::STATUS_CHECKED_OUT);
            $this->fail('Expected unpaid checkout to be blocked.');
        } catch (InvalidBookingTransitionException $e) {
            $this->assertStringContainsString('unpaid balance', $e->getMessage());
        }

        // QA-11: Authorized receivable override with reason succeeds & logs to policy_snapshot
        $checkedOut = app(BookingService::class)->changeStatus($checkedIn->fresh(), Booking::STATUS_CHECKED_OUT, [
            'allow_unpaid_checkout' => true,
            'override_reason' => 'Corporate receivable approved by GM',
        ]);
        $this->assertSame(Booking::STATUS_CHECKED_OUT, $checkedOut->status);
        $this->assertSame('Corporate receivable approved by GM', $checkedOut->policy_snapshot['unpaid_checkout_override']['reason'] ?? null);
    }

    /**
     * QA-15, QA-03, QA-12: Guest manifest names serialize properly in Admin Bookings,
     * Check-In & Out reflects partial arrivals, and Admin Payments displays modification context & safe decline label.
     */
    public function test_qa15_qa03_qa12_guest_names_partial_arrivals_and_modification_payment_ui(): void
    {
        $admin = $this->makeAdmin();
        $guest = $this->makeTourist();
        $unit = $this->makeUnit(['unit_number' => 'ROOM 31', 'price_per_night' => 1500]);

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', 'Asia/Manila'));

        $booking = app(BookingService::class)->createRegular([
            'unit' => $unit,
            'user_id' => $guest->id,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-22',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'guest_manifest' => [
                ['guest_index' => 1, 'is_primary' => true, 'first_name' => 'Maria', 'last_name' => 'Santos', 'age' => 35],
                ['guest_index' => 2, 'is_primary' => false, 'first_name' => 'Pedro', 'last_name' => 'Santos', 'age' => 32],
            ],
        ]);
        app(BookingService::class)->approvePayment($booking->payment);
        app(BookingService::class)->changeStatus($booking->fresh(), Booking::STATUS_CHECKED_IN);

        // Only 1 of 2 guests arrived
        $firstGuest = $booking->guests()->orderBy('guest_index')->first();
        $this->assertSame('Maria Santos', $firstGuest->full_name);
        $firstGuest->update(['checked_in_at' => now()]);

        // QA-15: Admin Bookings Details payload includes actual guest names
        $this->actingAs($admin)
            ->get(route('bookings.index', ['search' => $booking->reference_no]))
            ->assertOk()
            ->assertSee('Maria Santos')
            ->assertSee('Pedro Santos');

        // QA-15: Check-In & Out shows arrived vs booked KPI and 1/2 arrived
        $this->actingAs($admin)
            ->get(route('bookings.checkins'))
            ->assertOk()
            ->assertSee('1 arrived (2 booked)')
            ->assertSee('1/2 arrived');

        // QA-03 & QA-12: Pending modification deposit displays Current -> Proposed context in /payments and safe decline label in /payments/{id}
        $modPay = Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1500.00,
            'gateway' => 'gcash',
            'status' => 'pending',
            'metadata' => ['payment_purpose' => 'modification_deposit'],
        ]);
        $quote = BookingChangeQuote::create([
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
            'token_hash' => hash('sha256', 'qa03-token'),
            'selection' => ['check_out' => '2026-12-23'],
            'plan_hash' => hash('sha256', 'qa03-plan'),
            'result' => [
                'status' => 'awaiting_payment',
                'payment_id' => $modPay->id,
                'proposed_summary' => [
                    'check_in' => '2026-12-20',
                    'check_out' => '2026-12-23',
                    'units' => ['ROOM 31'],
                ],
                'financials' => [
                    'booking_total_centavos' => 450000,
                ],
            ],
            'deposit_payment_id' => $modPay->id,
            'expires_at' => now()->addHours(2),
        ]);
        $modPay->update(['metadata' => array_replace($modPay->metadata ?? [], ['booking_change_quote_id' => $quote->id])]);

        $this->actingAs($admin)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee('Modification Deposit')
            ->assertSee('Proposed ₱4,500.00');

        $this->actingAs($admin)
            ->get(route('payments.show', $modPay))
            ->assertOk()
            ->assertSee('Decline modification payment')
            ->assertDontSee('Reject and cancel booking');
    }

    /**
     * QA-10, QA-16, QA-23, QA-24: Overpayment refund button & submission, Admin extension adjustment log,
     * unified partial refund across /refunds and /reports, and /reports Currently Staying parity.
     */
    public function test_qa10_qa16_qa23_qa24_overpayment_refund_admin_adjustment_unified_refund_and_reports_parity(): void
    {
        $admin = $this->makeAdmin();
        $admin->update(['name' => 'Pat QA Admin']);
        $guest = $this->makeTourist();
        $unitA = $this->makeUnit(['unit_number' => 'ROOM 41', 'price_per_night' => 1000]);
        $unitB = $this->makeUnit(['unit_number' => 'ROOM 42', 'price_per_night' => 1000]);

        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', 'Asia/Manila'));

        // Booking 1: Confirmed + Checked-in (will be extended by Admin for QA-16)
        $stay = app(BookingService::class)->createRegular([
            'unit' => $unitA,
            'user_id' => $guest->id,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-21',
            'guests_count' => 2,
            'payment_method' => 'cash',
            'payment_plan' => 'full',
            'booking_source' => 'manual',
            'created_by' => $admin->id,
        ]);
        // QA-26: Front-desk cash collection stores actual staff name, never raw numeric ID
        $this->assertSame('Pat QA Admin', $stay->payment->metadata['cash_collections'][0]['by'] ?? null);

        app(BookingService::class)->changeStatus($stay->fresh(), Booking::STATUS_CHECKED_IN);

        // QA-16: Admin extends stay from 1 night to 2 nights -> financial_adjustments records the +₱1,000 delta
        $this->actingAs($admin)
            ->put(route('bookings.update', $stay), [
                'check_in' => '2026-12-20',
                'check_out' => '2026-12-22',
                'guests_count' => 2,
            ])
            ->assertSessionHas('success');

        $stayFresh = $stay->fresh();
        $adjustments = $stayFresh->policy_snapshot['financial_adjustments'] ?? [];
        $this->assertNotEmpty($adjustments);
        $this->assertSame('admin_modification', $adjustments[0]['type'] ?? null);
        $this->assertSame(100000, (int) ($adjustments[0]['delta_centavos'] ?? 0));

        // Booking 2: Ready to Check-in (STATUS_PAID, NOT checked in) — must NOT be counted as Currently Staying in /reports
        $ready = app(BookingService::class)->createRegular([
            'unit' => $unitB,
            'user_id' => $guest->id,
            'check_in' => '2026-12-20',
            'check_out' => '2026-12-21',
            'guests_count' => 3,
            'payment_method' => 'gcash',
            'payment_plan' => 'full',
            'booking_source' => 'online',
        ]);
        app(BookingService::class)->approvePayment($ready->payment);

        // QA-24: /reports Currently Staying excludes Ready to Check-in (counts only $stay = 2 guests, not $ready = +3)
        // AND surfaces Receivables, VAT, and Approved Discounts cards
        $reportsResp = $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Receivables')
            ->assertSee('Approved Discounts')
            ->assertViewHas('currentlyStayingGuestCount', 2);
        $this->assertCount(1, $reportsResp->viewData('currentlyStayingBookings'));

        // QA-21: /bookings/check-ins displays No-Show action on ready booking and transitions cleanly
        $this->actingAs($admin)
            ->get(route('bookings.checkins'))
            ->assertOk()
            ->assertSee('No-Show');

        // QA-10: Overpayment on active reservation exposes Request Refund button on My Bookings & creates RefundRequest
        $ready->update(['total_amount' => 600.00]); // Paid ₱1,000, Total ₱600 -> ₱400 overpayment
        $this->actingAs($guest)
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('Request Refund (₱400.00)')
            ->assertSee('1 Night')
            ->assertDontSee('1 Nights');

        $this->actingAs($guest)
            ->post(route('tourist.bookings.refund', $ready), [
                'refund_method' => 'gcash',
                'recipient_name' => 'Guest One',
                'recipient_account' => '09171234567',
                'reason' => 'Overpayment refund',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('refund_requests', [
            'booking_id' => $ready->id,
            'trigger_type' => \App\Models\RefundRequest::TRIGGER_OVERPAYMENT,
            'refund_amount' => 400.00,
            'status' => \App\Models\RefundRequest::STATUS_PENDING,
        ]);

        // QA-23: Direct partial refund on a cancelled booking via BookingService::refundPayment() syncs to refund_requests & /reports
        $cancelBooking = app(BookingService::class)->createRegular([
            'unit' => $this->makeUnit(['unit_number' => 'ROOM 43', 'price_per_night' => 1100]),
            'user_id' => $guest->id,
            'check_in' => '2026-12-25',
            'check_out' => '2026-12-26',
            'guests_count' => 2,
            'payment_method' => 'cash',
            'payment_plan' => 'full',
            'booking_source' => 'manual',
            'created_by' => $admin->id,
        ]);
        app(BookingService::class)->changeStatus($cancelBooking->fresh(), Booking::STATUS_CANCELLED, ['reason' => 'Admin cancel']);
        app(BookingService::class)->refundPayment($cancelBooking->payment->fresh(), 500.00, 'REF-PARTIAL-500', 'Partial refund', $admin);

        $this->assertDatabaseHas('refund_requests', [
            'booking_id' => $cancelBooking->id,
            'refund_amount' => 500.00,
            'status' => \App\Models\RefundRequest::STATUS_REFUNDED,
            'payout_reference' => 'REF-PARTIAL-500',
        ]);
        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('refundedAmount', 500.0);

        // QA-25: Web-authenticated PDF receipt download & Admin Booking Calendar
        $this->actingAs($guest)
            ->get(route('tourist.bookings.receipt.pdf', $stay))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin)
            ->get(route('bookings.calendar', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Booking Calendar')
            ->assertSee('ROOM 41');
    }

    /**
     * Pending-verification downpayment on the same booking reference is included in Modify Booking preview
     * and deducts from the required downpayment so only the remaining downpayment required is charged.
     */
    public function test_pending_verification_downpayment_is_credited_toward_required_downpayment_on_modify_and_reschedule(): void
    {
        $guest = $this->makeTourist();
        $room16 = $this->makeUnit(['unit_number' => 'ROOM 16', 'price_per_night' => 3000.00]);
        $room15 = $this->makeUnit(['unit_number' => 'ROOM 15', 'price_per_night' => 2000.00]);

        $group = app(BookingService::class)->createGroup(
            [$room16, $room15],
            [
                'check_in' => now()->addDays(10)->toDateString(),
                'check_out' => now()->addDays(13)->toDateString(), // 3 nights = ₱15,000 total, 50% downpayment = ₱7,500
                'guests_count' => 2,
                'adults' => 2,
                'children' => 0,
                'user_id' => $guest->id,
                'payment_method' => 'gcash',
                'payment_plan' => 'down',
                'booking_source' => 'online',
            ]
        );

        // Guest uploads GCash receipt for the ₱7,500 initial downpayment (still pending verification)
        foreach ($group as $item) {
            $item->payment->update([
                'status' => 'pending',
                'transaction_id' => '0123456789900',
                'proof_path' => 'payments/test-receipt.jpg',
                'metadata' => array_replace($item->payment->metadata ?? [], [
                    'guest_reference' => '0123456789900',
                ]),
            ]);
        }

        $lead = $group[0]->fresh();
        $curFin = $lead->financialSummary()['financials'];
        $this->assertSame(1500000, $curFin['booking_total_centavos']);
        $this->assertSame(750000, $curFin['required_deposit_centavos']);
        $this->assertSame(750000, $curFin['pending_payments_centavos']);
        $this->assertSame(0, $curFin['additional_deposit_centavos']);

        // Customer modifies/reschedules to 9 nights (₱45,000 total -> 50% required downpayment = ₱22,500)
        // Prior pending downpayment (₱7,500) must be included -> Remaining Down Payment Required = ₱15,000
        $preview = $this->actingAs($guest)
            ->postJson(route('tourist.bookings.modify.preview', $lead), [
                'new_accommodation_unit_id' => $room16->id,
                'reschedule_enabled' => true,
                'reschedule_check_in' => now()->addDays(10)->toDateString(),
                'reschedule_check_out' => now()->addDays(19)->toDateString(),
                'new_guests_count' => 2,
            ])
            ->assertOk();

        $preview->assertJsonPath('proposed.financials.booking_total_centavos', 4500000)
            ->assertJsonPath('proposed.financials.verified_payments_centavos', 0)
            ->assertJsonPath('proposed.financials.pending_payments_centavos', 750000)
            ->assertJsonPath('proposed.financials.required_deposit_centavos', 2250000)
            ->assertJsonPath('proposed.financials.additional_deposit_centavos', 1500000);
    }
}
