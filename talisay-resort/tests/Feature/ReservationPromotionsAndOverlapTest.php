<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReservationPromotionsAndOverlapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guest;
    private AccommodationUnit $room;
    private AccommodationUnit $cottage;
    private Discount $senior;
    private Discount $pwd;
    private Discount $studentPerGuest;
    private Discount $birthdayPerGuest;
    private Discount $birthdayBookingWide;
    private Discount $barkada;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', 'Asia/Manila'));

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);
        $this->guest = User::factory()->create(['role' => 'tourist', 'is_active' => true, 'account_status' => 'active', 'name' => 'Ana Reyes']);

        $this->room = AccommodationUnit::create([
            'unit_number' => 'Room 401', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 2000, 'is_available' => true,
        ]);
        $this->cottage = AccommodationUnit::create([
            'unit_number' => 'Cottage 401', 'unit_type' => 'cottage', 'variant' => 'normal',
            'max_occupancy' => 8, 'price_per_night' => 1500, 'is_available' => true,
        ]);

        PaymentMethod::updateOrCreate(['code' => 'gcash'], [
            'name' => 'GCash', 'icon' => 'bi-wallet2', 'account_name' => 'Talisay Resort',
            'account_number' => '09170000000', 'is_active' => true, 'sort_order' => 1,
        ]);
        PaymentMethod::updateOrCreate(['code' => 'cash'], [
            'name' => 'Cash on arrival', 'icon' => 'bi-cash', 'is_active' => true, 'sort_order' => 2,
        ]);

        $this->senior = Discount::create([
            'name' => 'Senior Citizen Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);
        $this->pwd = Discount::create([
            'name' => 'PWD Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);
        $this->studentPerGuest = Discount::create([
            'name' => 'Student Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);
        $this->birthdayPerGuest = Discount::create([
            'name' => 'Birthday Promo',
            'type' => Discount::TYPE_PERCENT,
            'value' => 14.01,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'requires_id' => true,
            'is_active' => true,
        ]);
        $this->birthdayBookingWide = Discount::create([
            'name' => 'Birthday Celebration Package',
            'type' => Discount::TYPE_PERCENT,
            'value' => 12,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'requires_id' => false,
            'is_active' => true,
        ]);
        $this->barkada = Discount::create([
            'name' => 'Barkada / Group Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10.01,
            'applies_to' => 'all',
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'requires_id' => false,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_discount_classification_separates_guest_classifications_from_reservation_promotions(): void
    {
        $this->assertTrue($this->senior->isGuestClassificationDiscount());
        $this->assertFalse($this->senior->isReservationPromotion());

        $this->assertTrue($this->pwd->isGuestClassificationDiscount());
        $this->assertFalse($this->pwd->isReservationPromotion());

        // Per-guest scoped Student & Birthday classify under Guest Classification
        $this->assertTrue($this->studentPerGuest->isGuestClassificationDiscount());
        $this->assertFalse($this->studentPerGuest->isReservationPromotion());

        $this->assertTrue($this->birthdayPerGuest->isGuestClassificationDiscount());
        $this->assertFalse($this->birthdayPerGuest->isReservationPromotion());

        // Entire-booking scoped Birthday & Barkada classify under Reservation Promotions
        $this->assertFalse($this->birthdayBookingWide->isGuestClassificationDiscount());
        $this->assertTrue($this->birthdayBookingWide->isReservationPromotion());

        $this->assertFalse($this->barkada->isGuestClassificationDiscount());
        $this->assertTrue($this->barkada->isReservationPromotion());
    }

    public function test_tourist_booking_form_shows_reservation_promotions_only_and_updated_copy(): void
    {
        $html = $this->actingAs($this->guest)
            ->get(route('public.booking'))
            ->assertOk()
            ->assertSee('Reservation Promotions')
            ->assertDontSee('Apply Discount')
            ->assertSee('Your discount will be reviewed after submission.')
            ->getContent();

        // Extract only the <select id="bookDiscountSelect">...</select> markup
        $this->assertSame(1, preg_match('/<select[^>]*id="bookDiscountSelect"[^>]*>(.*?)<\/select>/s', $html, $match));
        $promoSelectHtml = $match[1];

        $this->assertStringContainsString('Barkada / Group Discount', $promoSelectHtml);
        $this->assertStringContainsString('Birthday Celebration Package', $promoSelectHtml);
        $this->assertStringNotContainsString('Senior Citizen Discount', $promoSelectHtml);
        $this->assertStringNotContainsString('PWD Discount', $promoSelectHtml);
        $this->assertStringNotContainsString('Student Discount', $promoSelectHtml);
        $this->assertStringNotContainsString('Birthday Promo —', $promoSelectHtml);
    }

    public function test_admin_manual_booking_form_shows_only_reservation_promotions_in_promo_dropdown(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Reservation Promotions (Optional)')
            ->getContent();

        $this->assertSame(1, preg_match('/<select[^>]*id="manualDiscountSelect"[^>]*>(.*?)<\/select>/s', $html, $match));
        $manualPromoHtml = $match[1];

        $this->assertStringContainsString('Barkada / Group Discount', $manualPromoHtml);
        $this->assertStringContainsString('Birthday Celebration Package', $manualPromoHtml);
        $this->assertStringNotContainsString('Senior Citizen Discount', $manualPromoHtml);
        $this->assertStringNotContainsString('PWD Discount', $manualPromoHtml);
        $this->assertStringNotContainsString('Student Discount', $manualPromoHtml);
        $this->assertStringNotContainsString('Birthday Promo (', $manualPromoHtml);
    }

    public function test_tourist_booking_blocks_overlapping_guest_classification_and_reservation_promotion(): void
    {
        Storage::fake('public');

        $this->actingAs($this->guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $this->room->id,
                'booking_date' => '2026-12-20',
                'check_out_date' => '2026-12-21',
                'stay_type' => 'night',
                'guests_count' => 2,
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'gcash',
                'payment_plan' => 'down',
                'reference_number' => '9021847561099',
                'proof_image' => UploadedFile::fake()->image('gcash.jpg'),
                'discount_id' => $this->barkada->id,
                'guests' => [
                    [
                        'first_name' => 'Lola',
                        'last_name' => 'Reyes',
                        'age' => 68,
                        'discount_id' => $this->senior->id,
                        'id_number' => 'OSCA-7788',
                        'proof_image' => UploadedFile::fake()->image('osca.jpg'),
                    ],
                ],
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('discount_id');
    }

    public function test_tourist_and_admin_reject_ineligible_promotions_early_with_clear_reason(): void
    {
        Storage::fake('public');

        $roomsOnlyMinPromo = Discount::create([
            'name' => 'Room Luxury Promo',
            'type' => Discount::TYPE_PERCENT,
            'value' => 15,
            'applies_to' => 'room',
            'discount_scope' => Discount::SCOPE_ENTIRE_BOOKING,
            'min_amount' => 5000,
            'requires_id' => false,
            'is_active' => true,
        ]);

        // 1. Tourist selects rooms-only promotion on a cottage booking -> rejected early
        $this->actingAs($this->guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $this->cottage->id,
                'booking_date' => '2026-12-20',
                'check_out_date' => '2026-12-21',
                'stay_type' => 'night',
                'guests_count' => 2,
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561081',
                'proof_image' => UploadedFile::fake()->image('gcash1.jpg'),
                'discount_id' => $roomsOnlyMinPromo->id,
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('discount_id');

        // 2. Tourist selects room promotion below min_amount (₱2,000 < ₱5,000) -> rejected early
        $this->actingAs($this->guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $this->room->id,
                'booking_date' => '2026-12-20',
                'check_out_date' => '2026-12-21',
                'stay_type' => 'night',
                'guests_count' => 2,
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561082',
                'proof_image' => UploadedFile::fake()->image('gcash2.jpg'),
                'discount_id' => $roomsOnlyMinPromo->id,
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('discount_id');

        // 3. Admin manual booking rejects Senior Citizen in Reservation Promotions dropdown
        $this->actingAs($this->admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Juan',
                'last_name' => 'Cruz',
                'guest_phone' => '09178426391',
                'accommodation_unit_ids' => [$this->room->id],
                'booking_date' => '2026-12-22',
                'check_out_date' => '2026-12-23',
                'stay_type' => 'night',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
                'manual_payment_plan' => 'full',
                'discount_id' => $this->senior->id,
            ])
            ->assertSessionHasErrors('discount_id');

        // 4. Admin manual booking rejects overlapping guest discount + Barkada promotion
        $this->actingAs($this->admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Juan',
                'last_name' => 'Cruz',
                'guest_phone' => '09178426391',
                'accommodation_unit_ids' => [$this->room->id],
                'booking_date' => '2026-12-22',
                'check_out_date' => '2026-12-23',
                'stay_type' => 'night',
                'adults' => 2,
                'children' => 0,
                'payment_method' => 'cash',
                'manual_payment_plan' => 'full',
                'discount_id' => $this->barkada->id,
                'guests' => [
                    [
                        'first_name' => 'Lola',
                        'last_name' => 'Cruz',
                        'age' => 65,
                        'discount_id' => $this->senior->id,
                        'id_number' => 'OSCA-900',
                        'verified_in_person' => '1',
                    ],
                ],
            ])
            ->assertSessionHasErrors('discount_id');
    }

    public function test_valid_reservation_promotion_applies_configured_rate_cleanly(): void
    {
        $this->actingAs($this->admin)
            ->post(route('bookings.manual-store'), [
                'guest_type' => 'walk_in',
                'first_name' => 'Barkada',
                'last_name' => 'Leader',
                'guest_phone' => '09178426391',
                'accommodation_unit_ids' => [$this->room->id],
                'booking_date' => '2026-12-24',
                'check_out_date' => '2026-12-25',
                'stay_type' => 'night',
                'adults' => 4,
                'children' => 0,
                'payment_method' => 'cash',
                'manual_payment_plan' => 'full',
                'discount_id' => $this->barkada->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking = Booking::latest('id')->firstOrFail();
        // Configured 10.01% of ₱2,000.00 = ₱200.20 (preserves configured rate untouched)
        $this->assertSame($this->barkada->id, (int) $booking->discount_id);
        $this->assertEquals(200.20, round((float) $booking->discount_amount, 2));
        $this->assertEquals(1799.80, round((float) $booking->total_amount, 2));
    }
}
