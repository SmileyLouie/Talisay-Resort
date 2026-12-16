<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\BookingService;
use App\Services\XenditService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class XenditPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION_ID = 'ps-661f87c614802d6c402cd82d';

    private User $guest;

    private AccommodationUnit $unit;

    private string $sessionStatus = 'ACTIVE';

    private array $capture = [];

    private string $checkoutUrl = 'https://checkout-staging.xendit.co/sessions/ps-661f87c614802d6c402cd82d';

    private ?string $reference = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        $this->guest = User::factory()->create(['role' => 'tourist', 'phone' => '09171234567', 'name' => 'Juan Dela Cruz']);
        User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->unit = AccommodationUnit::create([
            'unit_number' => 'Room 01', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        PaymentMethod::ensureGatewayMethods();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function connect(): void
    {
        config(['services.xendit.secret_key' => 'xnd_development_testkey123', 'services.xendit.callback_token' => 'cb-token-1']);
    }

    private function fakeXendit(): void
    {
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            if ($request->method() === 'POST' && str_ends_with($url, '/sessions')) {
                $this->reference = $request['reference_id'];

                return Http::response($this->fakeSession([
                    'amount' => $request['amount'],
                    'expires_at' => $request['expires_at'],
                ]));
            }
            if ($request->method() === 'GET' && str_ends_with($url, '/sessions/'.self::SESSION_ID)) {
                return Http::response($this->fakeSession(['status' => $this->sessionStatus] + ($this->capture ? ['payment_id' => $this->capture['payment_id']] : [])));
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/sessions/'.self::SESSION_ID.'/cancel')) {
                return Http::response($this->fakeSession(['status' => 'CANCELED']));
            }
            if ($request->method() === 'GET' && str_contains($url, '/v3/payments/')) {
                return Http::response($this->capture);
            }
            if (str_ends_with($url, '/balance')) {
                return Http::response(['balance' => 2500]);
            }

            return Http::response(['message' => 'not faked'], 404);
        });
    }

    private function fakeSession(array $overrides = []): array
    {
        return array_merge([
            'payment_session_id' => self::SESSION_ID,
            'reference_id' => $this->reference,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'currency' => 'PHP',
            'country' => 'PH',
            'amount' => 1000,
            'status' => 'ACTIVE',
            'payment_link_url' => $this->checkoutUrl,
            'expires_at' => now()->addHours(2)->toIso8601String(),
            'business_id' => 'biz-1',
        ], $overrides);
    }

    private function bookWith(string $method)
    {
        return $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => $method,
            'agree_terms' => '1',
        ]);
    }

    /** Legacy gateway bookings for webhook/session tests (guests can no longer pick Xendit). */
    private function seedGatewayPayment(): Payment
    {
        $booking = app(BookingService::class)->createRegular([
            'user' => $this->guest,
            'unit' => $this->unit,
            'check_in' => '2026-12-05',
            'check_out' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'xendit',
            'booking_source' => 'online',
            'user_id' => $this->guest->id,
        ]);
        $payment = $booking->payment;
        $url = app(XenditService::class)->checkoutUrl($payment, 'http://localhost/paid', 'http://localhost/cancelled');
        $this->assertNotEmpty($url);
        $this->reference = $payment->fresh()->metadata['xendit']['reference_id'] ?? $this->reference;

        return $payment->fresh();
    }

    private function sendReceipt(Payment $payment, string $reference = '1234567890123', string $amount = '1000')
    {
        Storage::fake('public');

        return $this->actingAs($this->guest)->post(route('tourist.payments.upload-proof', $payment), [
            'from' => 'page',
            'reference_number' => $reference,
            'amount_sent' => $amount,
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
        ]);
    }

    private function markPaid(float $amount = 1000, string $currency = 'PHP'): void
    {
        $this->sessionStatus = 'COMPLETED';
        $this->capture = [
            'payment_id' => 'py-1402feb0-bb79-47ae-9d1e-e69394d3949c',
            'business_id' => 'biz-1',
            'currency' => $currency,
            'request_amount' => $amount,
            'capture_method' => 'AUTOMATIC',
            'channel_code' => 'QRPH',
            'captures' => [['capture_id' => 'cap-1', 'capture_amount' => $amount, 'capture_timestamp' => '2026-12-01T01:05:00Z']],
            'status' => 'SUCCEEDED',
        ];
    }

    private function webhook(string $token = 'cb-token-1', ?string $reference = null)
    {
        return $this->postJson('/xendit/webhook', [
            'event' => 'payment_session.completed',
            'business_id' => 'biz-1',
            'data' => [
                'payment_session_id' => self::SESSION_ID,
                'reference_id' => $reference ?? $this->reference,
                'status' => 'COMPLETED',
                'amount' => 1000,
            ],
        ], ['x-callback-token' => $token]);
    }

    public function test_guests_get_card_and_gcash_while_desk_keeps_cash(): void
    {
        SystemSetting::set('gcash_number', '09631180498');
        PaymentMethod::updateOrCreate(['code' => 'gcash'], ['name' => 'GCash', 'kind' => 'ewallet', 'account_number' => '09631180498', 'is_active' => true]);
        PaymentMethod::firstOrCreate(['code' => 'cash'], ['name' => 'Cash on arrival', 'kind' => 'cash', 'is_active' => true]);
        PaymentMethod::ensureGuestMethods();

        $this->assertSame(['card', 'gcash', 'gotyme'], PaymentMethod::guestCatalog()->pluck('code')->values()->all());
        $this->assertSame(['card', 'gcash', 'gotyme'], PaymentMethod::catalog()->pluck('code')->values()->all());
        $this->assertSame(['cash', 'card', 'gcash', 'gotyme'], PaymentMethod::deskCatalog()->pluck('code')->values()->all());
        $this->assertSame('GCash', PaymentMethod::labels()['gcash'], 'Old payments keep their method name.');
        $this->assertSame('Card', PaymentMethod::labels()['card']);
        $this->assertSame('GoTyme', PaymentMethod::labels()['gotyme']);
        $this->assertFalse(PaymentMethod::catalog()->contains(fn ($row) => $row->code === 'xendit'));
    }

    public function test_xendit_gateway_is_not_offered_to_guests(): void
    {
        Http::fake();

        $this->bookWith('xendit')->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Booking::count());
        Http::assertNothingSent();
    }

    public function test_opening_the_payment_twice_reuses_the_same_session(): void
    {
        $this->connect();
        $this->fakeXendit();
        $payment = $this->seedGatewayPayment();

        $this->actingAs($this->guest)->get(route('tourist.payments.pay-online', $payment))->assertRedirect($this->checkoutUrl);

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'GET' && str_contains($request->url(), '/sessions/'));
    }

    public function test_unexpected_checkout_address_is_not_opened(): void
    {
        $this->connect();
        $this->checkoutUrl = 'https://evil.example.com/pay';
        $this->fakeXendit();

        $booking = app(BookingService::class)->createRegular([
            'user' => $this->guest,
            'unit' => $this->unit,
            'check_in' => '2026-12-05',
            'check_out' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'xendit',
            'booking_source' => 'online',
            'user_id' => $this->guest->id,
        ]);
        $payment = $booking->payment;
        try {
            app(XenditService::class)->checkoutUrl($payment, 'http://localhost/paid', 'http://localhost/cancelled');
            $this->fail('Evil checkout URL should be rejected');
        } catch (\Throwable) {
            // expected when Xendit returns a non-checkout host
        }
        $this->assertArrayNotHasKey('xendit', $payment->fresh()->metadata ?? []);
    }

    public function test_webhook_needs_the_token_and_confirms_from_xendit(): void
    {
        $this->connect();
        $this->fakeXendit();
        $payment = $this->seedGatewayPayment();

        $this->webhook('wrong')->assertForbidden();
        $this->assertSame('pending', $payment->fresh()->status);

        $this->webhook()->assertOk();
        $this->assertSame('pending', $payment->fresh()->status, 'A webhook body alone must not confirm a payment.');

        $this->markPaid();
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();

        $payment->refresh();
        $this->assertSame('pending', $payment->status, 'Xendit money alone waits for the guest reference and receipt.');
        $this->assertSame('awaiting', $payment->metadata['proof_status']);
        $this->assertTrue(app(XenditService::class)->moneyReceived($payment));
        $this->assertSame(Booking::STATUS_PENDING, $payment->booking->status);
        $this->assertSame(1, NotificationModel::where('user_id', $this->guest->id)->where('title', 'Confirm your payment')->count());

        $this->sendReceipt($payment)->assertRedirect(route('tourist.payments.send', $payment))->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertTrue((bool) ($payment->metadata['xendit']['awaiting_staff_approval'] ?? false));
        $this->assertSame('1234567890123', $payment->metadata['guest_proof']['reference']);
        $this->assertNotNull($payment->proof_path);
        $this->assertSame('py-1402feb0-bb79-47ae-9d1e-e69394d3949c', $payment->transaction_id);
        $this->assertSame('QRPH', $payment->metadata['xendit']['channel']);
        $this->assertSame(1000.0, (float) $payment->metadata['xendit']['paid_amount']);
        $this->assertSame(Booking::STATUS_PENDING, $payment->booking->status);
        $this->assertSame(1, NotificationModel::where('user_id', $this->guest->id)->where('title', 'Payment Submitted')->count(), 'A repeated webhook must not submit twice.');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/v3/payments/') && $request->hasHeader('api-version', '2024-11-11'));
    }

    public function test_webhook_for_another_payment_reference_is_ignored(): void
    {
        $this->connect();
        $this->fakeXendit();
        $this->seedGatewayPayment();
        $this->markPaid();

        $this->webhook('cb-token-1', 'SOMETHING-ELSE')->assertOk()->assertJson(['message' => 'ignored']);

        $this->assertSame('pending', Payment::firstOrFail()->status);
    }

    public function test_guest_return_page_checks_with_xendit(): void
    {
        $this->connect();
        $this->fakeXendit();
        $payment = $this->seedGatewayPayment();
        $this->actingAs($this->guest);

        $this->get(route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'paid']))
            ->assertRedirect(route('tourist.payments.send', $payment));
        $this->sendReceipt($payment)
            ->assertSessionHas('error', 'Xendit has not received ₱1,000.00 for this booking yet, so the payment cannot be confirmed. Finish paying on Xendit, then enter your reference number and upload your receipt again.');
        $this->assertDatabaseHas('notifications_table', ['user_id' => $this->guest->id, 'title' => 'Payment not confirmed yet']);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->proof_path);

        $this->markPaid();
        $this->get(route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'paid']))
            ->assertRedirect(route('tourist.payments.send', $payment))
            ->assertSessionHas('success', "Xendit received your payment for {$payment->booking->reference_no}. Enter your reference number and upload your receipt to finish.");
        $this->assertSame('pending', $payment->fresh()->status);

        $this->actingAs($this->guest)->get(route('tourist.payments.send', $payment))
            ->assertOk()
            ->assertSee('Xendit received your payment.')
            ->assertSee('Transaction Reference Number')
            ->assertSee('Verify and confirm payment');

        $this->sendReceipt($payment, '1234567890123', '999')->assertSessionHas('error');
        $this->assertSame('pending', $payment->fresh()->status);

        $this->sendReceipt($payment)->assertSessionHas('success', "Thank you. Your online payment and receipt for {$payment->booking->reference_no} were received and are waiting for Admin/Staff approval.");
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertTrue((bool) ($payment->fresh()->metadata['xendit']['awaiting_staff_approval'] ?? false));
    }

    public function test_wrong_amount_or_currency_is_held_for_staff(): void
    {
        $this->connect();
        $this->fakeXendit();
        $payment = $this->seedGatewayPayment();

        $this->markPaid(400);
        app(XenditService::class)->sync($payment);
        app(XenditService::class)->sync($payment);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(1, NotificationModel::where('title', 'Xendit amount does not match')->distinct('message')->count('message'));

        $this->markPaid(1000, 'USD');
        app(XenditService::class)->sync($payment);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_payment_after_cancellation_alerts_staff_once(): void
    {
        $this->connect();
        $this->fakeXendit();
        $payment = $this->seedGatewayPayment();

        app(BookingService::class)->cancel($payment->booking, 'Guest changed plans');
        $this->assertSame('CANCELED', $payment->fresh()->metadata['xendit']['status']);

        $this->markPaid();
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();

        $this->assertNotSame('success', $payment->fresh()->status);
        $this->assertSame(1, NotificationModel::where('title', 'Online payment after cancellation')->distinct('message')->count('message'));
    }

    public function test_unpaid_xendit_booking_is_released_and_its_session_cancelled(): void
    {
        $this->connect();
        $this->fakeXendit();
        Carbon::setTestNow('2026-12-01 06:00');
        $payment = $this->seedGatewayPayment();

        Carbon::setTestNow('2026-12-01 09:00');
        app(AutomationService::class)->releaseUnpaidHolds();

        $this->assertSame(Booking::STATUS_EXPIRED, $payment->booking->fresh()->status);
        $this->assertSame('CANCELED', $payment->fresh()->metadata['xendit']['status']);
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/sessions/'.self::SESSION_ID.'/cancel'));
    }

    public function test_paid_xendit_booking_is_kept_when_the_hold_ends(): void
    {
        $this->connect();
        $this->fakeXendit();
        Carbon::setTestNow('2026-12-01 06:00');
        $payment = $this->seedGatewayPayment();
        $this->markPaid();

        Carbon::setTestNow('2026-12-01 09:00');
        app(AutomationService::class)->releaseUnpaidHolds();

        $this->assertSame(Booking::STATUS_PENDING, $payment->booking->fresh()->status, 'Money Xendit received keeps the booking while the guest sends the receipt.');
        $this->sendReceipt($payment)->assertSessionHas('success');
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertTrue((bool) ($payment->fresh()->metadata['xendit']['awaiting_staff_approval'] ?? false));
    }

    public function test_keys_come_from_env_and_admin_can_test_the_connection(): void
    {
        $this->connect();
        $this->fakeXendit();
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->assertSame('test', app(XenditService::class)->mode());
        $this->actingAs($admin)->withServerVariables(['SERVER_PORT' => 8001])
            ->post(route('maintenance.xendit.test'))
            ->assertSessionHas('success');

        $this->actingAs($admin)->withServerVariables(['SERVER_PORT' => 8001])
            ->get(route('maintenance.section', 'payments'))
            ->assertOk()
            ->assertSee('Card')
            ->assertSee('GCash')
            ->assertSee('GoTyme')
            ->assertDontSee('name="xendit_secret_key"', false);
    }

    public function test_admin_payments_page_lists_only_the_new_methods(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        PaymentMethod::updateOrCreate(['code' => 'gcash'], ['name' => 'GCash', 'kind' => 'ewallet', 'is_active' => true]);

        $this->actingAs($admin)->withServerVariables(['SERVER_PORT' => 8001])
            ->get(route('maintenance.section', 'payments'))
            ->assertOk()
            ->assertSee('Card')
            ->assertSee('GCash')
            ->assertSee('GoTyme')
            ->assertDontSee('Philippine payments')
            ->assertDontSee('Add all banks');
    }
}
