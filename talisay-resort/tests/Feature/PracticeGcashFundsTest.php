<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PracticeWallet;
use App\Models\User;
use App\Services\BookingService;
use App\Support\PracticeGcash;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PracticeGcashFundsTest extends TestCase
{
    use RefreshDatabase;

    private const REQUEST_ID = 'pr-8877c08a-740d-4153-9816-3d744ed197a5';

    private const PAYMENT_ID = 'py-90392f42-d98a-49ef-a7f3-abcezas12400';

    private User $guest;

    private User $admin;

    private AccommodationUnit $unit;

    private bool $simulated = false;

    private ?string $reference = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        $this->guest = User::factory()->create(['role' => 'tourist', 'name' => 'Ana Cruz']);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->unit = AccommodationUnit::create([
            'unit_number' => 'Room 01', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        PaymentMethod::ensureGatewayMethods();
        config(['services.xendit.secret_key' => 'xnd_development_testkey123']);
        $this->fakeXendit();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fakeXendit(): void
    {
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            if ($request->method() === 'POST' && str_ends_with($url, '/v3/payment_requests')) {
                $this->reference = $request['reference_id'];

                return Http::response($this->paymentRequest('REQUIRES_ACTION'), 201);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/v3/payment_requests/'.self::REQUEST_ID.'/simulate')) {
                $this->simulated = true;

                return Http::response(['status' => 'PENDING', 'message' => 'processing']);
            }
            if ($request->method() === 'GET' && str_ends_with($url, '/v3/payment_requests/'.self::REQUEST_ID)) {
                return Http::response($this->paymentRequest($this->simulated ? 'SUCCEEDED' : 'REQUIRES_ACTION'));
            }
            if ($request->method() === 'GET' && str_ends_with($url, '/v3/payments/'.self::PAYMENT_ID)) {
                return Http::response([
                    'payment_id' => self::PAYMENT_ID,
                    'payment_request_id' => self::REQUEST_ID,
                    'business_id' => 'biz-1',
                    'currency' => 'PHP',
                    'request_amount' => 1000,
                    'channel_code' => 'QRPH',
                    'status' => 'SUCCEEDED',
                    'captures' => [['capture_id' => 'cap-1', 'capture_amount' => 1000, 'capture_timestamp' => '2026-12-01T01:05:00Z']],
                ]);
            }
            if (str_ends_with($url, '/balance')) {
                return Http::response(['balance' => 1000]);
            }

            return Http::response(['message' => 'not faked'], 404);
        });
    }

    private function paymentRequest(string $status): array
    {
        return [
            'payment_request_id' => self::REQUEST_ID,
            'reference_id' => $this->reference,
            'business_id' => 'biz-1',
            'type' => 'PAY',
            'country' => 'PH',
            'currency' => 'PHP',
            'request_amount' => 1000,
            'channel_code' => 'QRPH',
            'status' => $status,
        ] + ($status === 'SUCCEEDED' ? ['latest_payment_id' => self::PAYMENT_ID] : []);
    }

    private function bookWithGcash(): Payment
    {
        $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'xendit_gcash',
            'agree_terms' => '1',
        ])->assertRedirect();

        return Payment::firstOrFail();
    }

    private function payWithWallet(Payment $payment, string $number = '09171230001', string $pin = '1234')
    {
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.number', $payment), ['number' => $number]);
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pin', $payment), ['pin' => $pin]);

        return $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pay', $payment));
    }

    private function sendReceipt(Payment $payment)
    {
        Storage::fake('public');

        return $this->actingAs($this->guest)->post(route('tourist.payments.upload-proof', $payment), [
            'from' => 'page',
            'reference_number' => '1234567890123',
            'amount_sent' => (string) $payment->amount,
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
        ]);
    }

    public function test_ten_practice_wallets_exist_with_hashed_pins(): void
    {
        $this->assertSame(10, PracticeWallet::count());
        $wallet = PracticeWallet::where('number', '09171230001')->firstOrFail();
        $this->assertNotSame('1234', $wallet->pin_hash);
        $this->assertTrue(PracticeGcash::checkPin($wallet, '1234'));
        $this->assertFalse(PracticeGcash::checkPin($wallet, '0000'));
        $this->assertArrayNotHasKey('pin_hash', $wallet->toArray());
    }

    public function test_gcash_booking_opens_the_practice_wallet_in_test_mode(): void
    {
        $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'xendit_gcash',
            'agree_terms' => '1',
        ])->assertRedirect(route('tourist.payments.gcash', ['payment' => Payment::firstOrFail(), 'from' => 'portal']));

        $this->actingAs($this->guest)->get(route('tourist.payments.gcash', Payment::firstOrFail()))
            ->assertOk()
            ->assertSee('Enter your GCash mobile number.')
            ->assertSee('Never type your real GCash MPIN here.');
        Http::assertNothingSent();
    }

    public function test_paying_with_a_practice_wallet_goes_through_xendit(): void
    {
        $payment = $this->bookWithGcash();

        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.number', $payment), ['number' => '09999999999'])
            ->assertSessionHasErrors('number');
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.number', $payment), ['number' => '+63 917 123 0001']);
        $this->actingAs($this->guest)->get(route('tourist.payments.gcash', $payment))->assertSee('Hi, Juan!');
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pin', $payment), ['pin' => '9999'])
            ->assertSessionHasErrors('pin');
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pin', $payment), ['pin' => '1234']);
        $this->actingAs($this->guest)->get(route('tourist.payments.gcash', $payment))->assertSee('Confirm payment')->assertSee('₱50,000.00', false);

        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pay', $payment))
            ->assertRedirect(route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'paid', 'from' => 'portal']));
        $this->actingAs($this->guest)->get(route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'paid', 'from' => 'portal']))
            ->assertRedirect(route('tourist.payments.send', $payment));
        $this->assertSame('pending', $payment->fresh()->status);

        $this->sendReceipt($payment)->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertTrue((bool) ($payment->metadata['xendit']['awaiting_staff_approval'] ?? false));
        $this->assertSame(self::PAYMENT_ID, $payment->transaction_id);
        $this->assertSame(self::REQUEST_ID, $payment->metadata['xendit']['payment_request_id']);
        $this->assertSame('QRPH', $payment->metadata['xendit']['channel']);
        $this->assertSame(Booking::STATUS_PENDING, $payment->booking->status);
        $this->assertSame(49000.0, (float) PracticeWallet::where('number', '09171230001')->value('balance'));

        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v3/payment_requests')
            && $request['channel_code'] === 'QRPH'
            && ! isset($request['channel_properties'])
            && $request['type'] === 'PAY'
            && (float) $request['request_amount'] === 1000.0
            && str_starts_with($request['reference_id'], 'TBR-'.$payment->id.'-')
            && $request->hasHeader('api-version', '2024-11-11'));
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/simulate') && (float) $request['amount'] === 1000.0);

        $this->actingAs($this->admin)->post(route('payments.approve', $payment))->assertRedirect();
        $this->assertSame('success', $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_PAID, $payment->booking->fresh()->status);

        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pay', $payment))->assertRedirect(route('tourist.bookings'));
    }

    public function test_pin_locks_after_five_wrong_tries(): void
    {
        $payment = $this->bookWithGcash();
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.number', $payment), ['number' => '09171230002']);

        foreach (range(1, 5) as $try) {
            $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pin', $payment), ['pin' => '0000']);
        }
        $this->actingAs($this->guest)->post(route('tourist.payments.gcash.pin', $payment), ['pin' => '2345'])
            ->assertSessionHasErrors(['pin' => 'Too many wrong tries. Try again in 10 minutes.']);
        $this->actingAs($this->guest)->get(route('tourist.payments.gcash', $payment))->assertSee('Enter your 4-digit MPIN');
    }

    public function test_practice_wallet_is_off_with_a_live_key(): void
    {
        config(['services.xendit.secret_key' => 'xnd_production_livekey123']);
        $this->assertFalse(PracticeGcash::enabled());

        Http::fake(fn () => Http::response([
            'payment_session_id' => 'ps-661f87c614802d6c402cd82d', 'reference_id' => 'TBR-1-1', 'session_type' => 'PAY',
            'amount' => 1000, 'currency' => 'PHP', 'status' => 'ACTIVE', 'business_id' => 'biz-1',
            'payment_link_url' => 'https://checkout.xendit.co/sessions/ps-661f87c614802d6c402cd82d', 'expires_at' => now()->addHour()->toIso8601String(),
        ]));
        $payment = $this->bookWithGcash();

        $this->actingAs($this->guest)->get(route('tourist.payments.gcash', $payment))->assertRedirect(route('tourist.payments.pay-online', $payment));
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/sessions') && $request['allowed_payment_channels'] === ['GCASH']);
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), '/simulate'));
    }

    public function test_admin_can_record_a_refund_without_resort_funds(): void
    {
        $payment = $this->bookWithGcash();
        $this->payWithWallet($payment);
        $this->sendReceipt($payment);
        $this->actingAs($this->admin)->post(route('payments.approve', $payment))->assertRedirect();

        app(BookingService::class)->cancel($payment->booking->fresh(), 'Change of plans');
        $payment->refresh();
        $this->assertSame('due', $payment->refundState());
        $due = $payment->suggestedRefund();
        $this->assertGreaterThan(0, $due);

        $this->actingAs($this->admin)->post(route('payments.refund', $payment), [
            'refund_amount' => $due,
            'refund_reference' => 'REF-1',
        ])->assertSessionHas('success');

        $sent = $payment->fresh()->refundSent();
        $this->assertSame($due, (float) $sent['amount']);
        $this->assertSame('REF-1', $sent['reference']);
        $this->assertArrayNotHasKey('from_funds', $sent);
    }
}
