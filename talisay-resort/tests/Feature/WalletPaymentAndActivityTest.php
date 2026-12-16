<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WalletPaymentAndActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private AccommodationUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        Storage::fake('public');
        $this->guest = User::factory()->create(['role' => 'tourist', 'name' => 'Ana Cruz']);
        $this->unit = AccommodationUnit::create([
            'unit_number' => 'Room 01',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 6,
            'price_per_night' => 1000,
            'is_available' => true,
        ]);
        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash',
            'kind' => 'ewallet',
            'account_name' => 'Resort Owner',
            'account_number' => '09170000000',
            'is_active' => true,
            'sort_order' => 3,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** The website booking form: the GCash reference and receipt are sent together with the booking. */
    private function book(array $extra = [], ?AccommodationUnit $unit = null)
    {
        return $this->actingAs($this->guest)->post('/tourist/bookings', $extra + [
            'accommodation_unit_id' => ($unit ?? $this->unit)->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'reference_number' => '1234567890123',
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
            'wizard' => '1',
            'agree_terms' => '1',
        ]);
    }

    /** A GCash booking still waiting for its receipt, the way the phone app creates it before the payment screen. */
    private function bookWithoutProof(): Payment
    {
        $booking = app(BookingService::class)->createRegular([
            'unit' => $this->unit,
            'check_in' => '2026-12-05',
            'check_out' => '2026-12-06',
            'guests_count' => 2,
            'user_id' => $this->guest->id,
            'payment_method' => 'gcash',
            'booking_source' => 'online',
        ]);

        return $booking->payment;
    }

    private function snorkeling(): ResortActivity
    {
        return ResortActivity::create([
            'title' => 'Snorkeling',
            'price' => 200,
            'max_guests' => 4,
            'daily_limit' => 3,
            'is_active' => true,
            'is_bookable' => true,
        ]);
    }

    private function sendProof(Payment $payment, array $extra = [])
    {
        return $this->actingAs($this->guest)->post(route('tourist.payments.upload-proof', $payment), $extra + [
            'from' => 'page',
            'reference_number' => '1234567890123',
            'amount_sent' => (string) $payment->amount,
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
        ]);
    }

    public function test_activity_price_counts_people_and_daily_limit_blocks_overbooking(): void
    {
        $activity = $this->snorkeling();

        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 2]])
            ->assertRedirect();
        $booking = Booking::firstOrFail();
        $this->assertSame(1400.0, (float) $booking->total_amount);
        $this->assertSame(2, (int) $booking->activities()->first()->quantity);
        $this->assertSame([$activity->id => 2], ResortActivity::peopleBookedOn('2026-12-05'));

        $other = AccommodationUnit::create([
            'unit_number' => 'Room 02',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 6,
            'price_per_night' => 1000,
            'is_available' => true,
        ]);
        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 2]], $other)
            ->assertSessionHas('error', 'Snorkeling only has 1 spot left on 12/05/2026. Choose 1 or fewer people.');

        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 5]], $other)
            ->assertSessionHas('error', 'Snorkeling takes up to 4 people per booking.');

        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 1]], $other)
            ->assertRedirect();
        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 1], 'booking_date' => '2026-12-05', 'check_out_date' => '2026-12-06'], AccommodationUnit::create([
            'unit_number' => 'Room 03',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 6,
            'price_per_night' => 1000,
            'is_available' => true,
        ]))->assertSessionHas('error', 'Snorkeling is fully booked on 12/05/2026. Remove it or choose another date.');
    }

    public function test_website_wallet_booking_needs_the_receipt_and_waits_for_approval(): void
    {
        $this->book(['reference_number' => '', 'proof_image' => null])
            ->assertSessionHasErrors(['reference_number', 'proof_image']);
        $this->assertSame(0, Booking::count());

        $response = $this->book();
        $payment = Payment::firstOrFail();
        $response->assertRedirect(route('public.booking', ['done' => $payment->booking->reference_no]));

        $this->assertSame('gcash', $payment->gateway);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('1234567890123', $payment->transaction_id);
        $this->assertNotNull($payment->proof_path);
    }

    public function test_app_wallet_booking_opens_the_payment_page_instead_of_paying(): void
    {
        $payment = $this->bookWithoutProof();

        $this->assertSame('gcash', $payment->gateway);
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->proof_path);

        $this->actingAs($this->guest)->get(route('tourist.payments.send', $payment))
            ->assertOk()
            ->assertSee('Send exactly ₱1,000.00')
            ->assertSee('09170000000')
            ->assertSee('Resort Owner')
            ->assertSee('Auto-Generated QR')
            ->assertSee('Pay with GCash Now');
    }

    public function test_proof_needs_a_valid_unused_reference_and_the_exact_amount(): void
    {
        $payment = $this->bookWithoutProof();
        $page = route('tourist.payments.send', $payment);

        $this->sendProof($payment, ['reference_number' => '12345'])
            ->assertRedirect($page)
            ->assertSessionHas('error');
        $this->sendProof($payment, ['amount_sent' => '900'])
            ->assertRedirect($page)
            ->assertSessionHas('error', 'The amount must be exactly ₱1,000.00. You entered ₱900.00. Send the exact amount, or contact the resort if you already sent a different amount.');
        $this->sendProof($payment, ['proof_image' => null])->assertSessionHasErrors('proof_image');

        Payment::create(['booking_id' => $payment->booking_id, 'amount' => 50, 'gateway' => 'gcash', 'status' => 'success', 'transaction_id' => '9999999999999']);
        $this->sendProof($payment, ['reference_number' => '9999999999999'])
            ->assertSessionHas('error', 'This reference number was already used for another payment. Check your receipt and enter the reference for this payment.');

        $this->assertNull($payment->fresh()->proof_path);

        $this->sendProof($payment)->assertRedirect(route('tourist.bookings.receipt', $payment->booking))->assertSessionHas('success');
        $payment->refresh();
        $this->assertSame('1234567890123', $payment->transaction_id);
        $this->assertNotNull($payment->proof_path);
        $this->assertSame('submitted', $payment->metadata['proof_status']);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('pending', $payment->booking->status);

        $this->actingAs($this->guest)->get($page)->assertSee('Payment submitted for verification');
    }

    public function test_admin_can_send_a_wrong_receipt_back_and_the_guest_sends_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $payment = $this->bookWithoutProof();
        $this->sendProof($payment)->assertSessionHas('success');

        $this->actingAs($admin)->post(route('payments.reject', $payment), [
            'ask_again' => '1',
            'reason' => 'The amount received does not match the amount due',
        ])->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('rejected', $payment->metadata['proof_status']);
        $this->assertSame(Booking::STATUS_PENDING, $payment->booking->status);
        $this->assertDatabaseHas('notifications_table', ['user_id' => $this->guest->id, 'title' => 'Please send your payment proof again']);

        $this->actingAs($this->guest)->get(route('tourist.payments.send', $payment))
            ->assertSee('Your last payment proof was not accepted.')
            ->assertSee('The amount received does not match the amount due');

        foreach (['555566677788', '55556667778889', 'A5555666777888', '5555 666 777888'] as $reference) {
            $this->sendProof($payment, ['reference_number' => $reference])
                ->assertSessionHas('error', 'Please enter exactly 13 digits.');
        }
        $this->assertSame('failed', $payment->fresh()->status);

        $this->sendProof($payment, ['reference_number' => '0555666777888'])->assertSessionHas('success');
        $payment->refresh();
        $this->assertSame('0555666777888', $payment->transaction_id);
        $this->assertNull(PaymentMethod::referenceError('gotyme', 'BANK-12345'));
        $this->assertSame('pending', $payment->status);
        $this->assertSame('submitted', $payment->metadata['proof_status']);
        $this->assertArrayNotHasKey('proof_rejected_reason', $payment->metadata);
    }

    public function test_card_payment_automatically_pays_and_credits_admin_card(): void
    {
        PaymentMethod::updateOrCreate(['code' => 'card'], [
            'name' => 'Card',
            'kind' => 'card',
            'account_name' => 'LOUIE JAY CALACAT',
            'account_number' => '4532 0198 7654 3210',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-08',
            'check_out_date' => '2026-12-09',
            'guests_count' => 2,
            'payment_method' => 'card',
            'card_last_four' => '9876',
            'agree_terms' => '1',
        ]);

        $booking = Booking::latest('id')->firstOrFail();
        $payment = $booking->payment;

        $response->assertRedirect(route('tourist.bookings.receipt', $booking));
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertSame('card', $payment->gateway);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('9876', $payment->card_last_four);
        $this->assertStringStartsWith('CRD-', (string) $payment->transaction_id);
        $this->assertSame('LOUIE JAY CALACAT', $payment->metadata['card_settlement']['admin_card_name']);
        $this->assertSame('4532 0198 7654 3210', $payment->metadata['card_settlement']['admin_card_number']);
        $this->assertFalse((bool) $payment->metadata['card_settlement']['auto_settled']);
    }

    public function test_qr_app_launcher_route_renders_gcash_and_gotyme_deep_links(): void
    {
        $this->get('/pay/open/gcash?amount=1500.00&number=09631180498&name=LOUIE+JAY+CALACAT')
            ->assertOk()
            ->assertSee('Open GCash App')
            ->assertSee('09631180498')
            ->assertSee('1,500.00')
            ->assertSee('com.globe.gcash.android');

        $this->get('/pay/open/gotyme?amount=2400.00&number=09631180498&name=LOUIE+JAY+CALACAT')
            ->assertOk()
            ->assertSee('Open GoTyme Bank App')
            ->assertSee('09631180498')
            ->assertSee('2,400.00')
            ->assertSee('ph.gotyme.app');
    }
}
