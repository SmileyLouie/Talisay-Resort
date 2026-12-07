<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileAppParityTest extends TestCase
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
        PaymentMethod::firstOrCreate(['code' => 'cash'], ['name' => 'Cash on arrival', 'kind' => 'cash', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function connectXendit(): void
    {
        config(['services.xendit.secret_key' => 'xnd_development_testkey123', 'services.xendit.callback_token' => 'cb-token-1']);
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            if ($request->method() === 'POST' && str_ends_with($url, '/sessions')) {
                $this->reference = $request['reference_id'];

                return Http::response($this->fakeSession(['amount' => $request['amount'], 'expires_at' => $request['expires_at']]));
            }
            if ($request->method() === 'GET' && str_ends_with($url, '/sessions/'.self::SESSION_ID)) {
                return Http::response($this->fakeSession(['status' => $this->sessionStatus] + ($this->capture ? ['payment_id' => $this->capture['payment_id']] : [])));
            }
            if ($request->method() === 'GET' && str_contains($url, '/v3/payments/')) {
                return Http::response($this->capture);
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

    private function markPaid(float $amount): void
    {
        $this->sessionStatus = 'COMPLETED';
        $this->capture = [
            'payment_id' => 'py-1402feb0-bb79-47ae-9d1e-e69394d3949c',
            'business_id' => 'biz-1',
            'currency' => 'PHP',
            'request_amount' => $amount,
            'capture_method' => 'AUTOMATIC',
            'channel_code' => 'QRPH',
            'captures' => [['capture_id' => 'cap-1', 'capture_amount' => $amount, 'capture_timestamp' => '2026-12-01T01:05:00Z']],
            'status' => 'SUCCEEDED',
        ];
    }

    private function sendReceipt(Payment $payment, string $amount)
    {
        return $this->postJson("/api/payments/{$payment->id}/upload-proof", [
            'reference_number' => '1234567890123',
            'amount_sent' => $amount,
            'proof' => UploadedFile::fake()->image('receipt.jpg'),
        ]);
    }

    public function test_payment_info_matches_the_web_booking_page(): void
    {
        ResortActivity::create(['title' => 'Snorkeling', 'price' => 200, 'max_guests' => 4, 'daily_limit' => 3, 'is_active' => true, 'is_bookable' => true]);

        $info = $this->getJson('/api/mobile/payment-info')->assertOk()->json();

        $this->assertSame(['card', 'gcash', 'gotyme'], collect($info['methods'])->pluck('code')->values()->all());
        $this->assertSame('Card', collect($info['methods'])->firstWhere('code', 'card')['name']);
        $this->assertSame('Auto-pay to Admin Card', collect($info['methods'])->firstWhere('code', 'card')['hint']);
        $this->assertSame('GCash', collect($info['methods'])->firstWhere('code', 'gcash')['name']);
        $this->assertSame('Resort GCash account + receipt', collect($info['methods'])->firstWhere('code', 'gcash')['hint']);
        $this->assertSame('GoTyme', collect($info['methods'])->firstWhere('code', 'gotyme')['name']);
        $this->assertSame('Resort GoTyme account + receipt', collect($info['methods'])->firstWhere('code', 'gotyme')['hint']);
        $this->assertSame(3, $info['activities'][0]['daily_limit']);
        $this->assertSame(4, $info['activities'][0]['max_guests']);
        $this->assertNotEmpty($info['hour_options']);
        $this->assertArrayHasKey('activity_usage', $info);
        $this->assertArrayHasKey('exclusive_busy', $info);
        $this->assertTrue($info['guest_proof']);

        $site = $this->getJson('/api/mobile/site')->assertOk()->json();
        $this->assertSame('Welcome to Talisay', $site['hero']['title']);
        $this->assertSame('Beach Resort.', $site['hero']['title_accent']);
        $this->assertSame(['google', 'facebook'], array_keys($site['social_login']));
        $this->assertNotEmpty($site['policies']['cancellation']);
        $this->assertStringContainsString('GCash', $site['policies']['payment']);
        $this->assertStringNotContainsString('Cash on arrival', $site['policies']['payment']);
        $this->assertStringEndsWith('/terms', parse_url($site['links']['terms'], PHP_URL_PATH));
        $this->assertNotEmpty($site['links']['forgot_password']);
    }

    public function test_app_booking_pays_with_gcash_then_receipt(): void
    {
        Storage::fake('public');
        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash', 'kind' => 'ewallet', 'is_active' => true,
            'account_name' => 'LOUIE JAY CALACAT', 'account_number' => '09631180498',
        ]);
        $activity = ResortActivity::create(['title' => 'Snorkeling', 'price' => 200, 'max_guests' => 4, 'daily_limit' => 3, 'is_active' => true, 'is_bookable' => true]);
        Sanctum::actingAs($this->guest);

        $created = $this->postJson('/api/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'activity_ids' => [$activity->id],
            'activity_people' => [(string) $activity->id => 2],
        ])->assertCreated();

        $created->assertJsonPath('checkout_url', null)
            ->assertJsonPath('booking.activities.0.quantity', 2);
        $payment = Payment::firstOrFail();
        $this->assertSame(1400.0, (float) $payment->amount);
        $this->assertSame('gcash', $payment->gateway);

        $this->sendReceipt($payment, '1400')->assertOk();
        $this->assertSame('1234567890123', $payment->fresh()->transaction_id);
        $this->assertSame('submitted', $payment->fresh()->metadata['proof_status'] ?? null);

        $this->getJson('/api/my-bookings')->assertOk();
    }

    public function test_app_booking_respects_activity_spots(): void
    {
        $activity = ResortActivity::create(['title' => 'Kayak', 'price' => 100, 'max_guests' => 4, 'daily_limit' => 3, 'is_active' => true, 'is_bookable' => true]);
        Sanctum::actingAs($this->guest);

        $this->postJson('/api/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'activity_ids' => [$activity->id],
            'activity_people' => [(string) $activity->id => 4],
        ])->assertStatus(409);

        $this->postJson('/api/bookings', [
            'accommodation_unit_id' => $this->unit->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'gcash',
            'activity_ids' => [$activity->id],
            'activity_people' => [(string) $activity->id => 3],
        ])->assertCreated()->assertJsonPath('booking.payment_state.step', 'send_proof')->assertJsonPath('checkout_url', null);

        $usage = $this->getJson('/api/mobile/payment-info')->json('activity_usage');
        $this->assertSame(3, $usage[(string) $activity->id]['2026-12-05']);
    }

    public function test_xendit_sends_the_phone_to_a_public_return_page(): void
    {
        $this->get('/app/payment-return?result=paid')->assertOk()->assertSee('Go back to the Talisay app');
        $this->get('/app/payment-return?result=cancelled')->assertOk()->assertSee('Payment not finished');
    }
}
