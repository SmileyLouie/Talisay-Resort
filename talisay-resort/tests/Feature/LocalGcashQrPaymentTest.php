<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LocalGcashQrPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private AccommodationUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        Storage::fake('public');

        $this->guest = User::factory()->create(['role' => 'tourist', 'name' => 'Ivan Pagadora']);
        $this->unit = AccommodationUnit::create([
            'unit_number' => 'ROOM 2',
            'unit_type' => 'room',
            'variant' => 'normal',
            'max_occupancy' => 4,
            'price_per_night' => 1500,
            'is_available' => true,
        ]);

        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash',
            'kind' => 'ewallet',
            'account_name' => 'LOUIE JAY CALACAT',
            'account_number' => '09631180498',
            'is_active' => true,
            'sort_order' => 3,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_localhost_gcash_qr_booking_and_confirmation_flow(): void
    {
        // 1. Guest books with GCash + auto-generated QR (no upfront fake receipt needed).
        $bookResp = $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-07',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'gcash_method' => 'qr',
            'payment_plan' => 'full',
            'wizard' => '1',
            'agree_terms' => '1',
        ]);

        $booking = Booking::firstOrFail();
        $payment = $booking->payment()->firstOrFail();

        $bookResp->assertRedirect(route('tourist.payments.send', $payment));
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertSame('pending', $payment->status);

        // 2. Payment checkout page auto-generates the unique localhost QR URL.
        $sendResp = $this->actingAs($this->guest)->get(route('tourist.payments.send', $payment));
        $sendResp->assertOk();
        $sendResp->assertSee('localGcashQrBox');
        $sendResp->assertSee('Auto-Generated QR');

        $payment->refresh();
        $token = $payment->metadata['gcash_qr_token'] ?? null;
        $this->assertNotEmpty($token);

        // 3. Live polling endpoint reports pending before payment.
        $this->actingAs($this->guest)
            ->getJson(route('tourist.payments.gcash-status', $payment))
            ->assertOk()
            ->assertJson(['paid' => false, 'status' => 'pending']);

        // 4. Opening the scanned/clicked localhost QR URL renders the GCash payment screen (even without login).
        $qrResp = $this->get(route('gcash.qr.checkout', ['token' => $token]));
        $qrResp->assertOk();
        $qrResp->assertSee('GCash');
        $qrResp->assertSee('3,000.00');

        // 5. Confirming payment on the GCash screen executes smoothly end-to-end.
        $confirmResp = $this->post(route('gcash.qr.confirm', ['token' => $token]), [
            'mobile_number' => '09171230001',
            'mpin' => '1234',
        ]);
        $confirmResp->assertRedirect(route('gcash.qr.checkout', ['token' => $token]));

        $payment->refresh();
        $booking->refresh();

        $this->assertSame('pending', $payment->status);
        $this->assertSame('submitted', $payment->metadata['proof_status'] ?? null);
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertMatchesRegularExpression('/^\d{13}$/', (string) $payment->transaction_id);
        $this->assertNotEmpty($payment->proof_path);
        Storage::disk('public')->assertExists($payment->proof_path);

        // 6. Live polling endpoint reports submitted while waiting for Admin/Staff approval.
        $this->actingAs($this->guest)
            ->getJson(route('tourist.payments.gcash-status', $payment))
            ->assertOk()
            ->assertJson([
                'paid' => false,
                'submitted' => true,
                'status' => 'pending',
                'booking_status' => Booking::STATUS_PENDING,
                'reference_no' => $payment->transaction_id,
            ]);

        // 7. Re-visiting the QR URL shows the submitted GCash receipt & reference number (no duplicate form).
        $receiptResp = $this->get(route('gcash.qr.checkout', ['token' => $token]));
        $receiptResp->assertOk();
        $receiptResp->assertSee('Payment Submitted!');
        $receiptResp->assertSee($payment->transaction_id);

        // 8. Once Admin approves the payment, status updates to paid = true and shows Successfully Paid!
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('payments.approve', $payment))->assertRedirect();

        $this->actingAs($this->guest)
            ->getJson(route('tourist.payments.gcash-status', $payment))
            ->assertOk()
            ->assertJson([
                'paid' => true,
                'status' => 'success',
                'booking_status' => Booking::STATUS_PAID,
                'reference_no' => $payment->transaction_id,
            ]);

        $this->get(route('gcash.qr.checkout', ['token' => $token]))
            ->assertOk()
            ->assertSee('Successfully Paid!')
            ->assertSee($payment->transaction_id);
    }
}
