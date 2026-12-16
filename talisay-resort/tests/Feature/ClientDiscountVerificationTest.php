<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientDiscountVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedUnitAndGcash(): AccommodationUnit
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'gcash'],
            [
                'name' => 'GCash',
                'icon' => 'bi-wallet2',
                'is_active' => true,
                'account_name' => 'Talisay Resort',
                'account_number' => '09174829103',
                'sort_order' => 1,
            ]
        );

        return AccommodationUnit::create([
            'unit_number' => 'ROOM 20',
            'unit_type' => 'room',
            'variant' => 'deluxe',
            'max_adults' => 4,
            'max_children' => 2,
            'max_guests' => 6,
            'price_per_night' => 2000,
            'price_per_hour' => 300,
            'is_available' => true,
        ]);
    }

    public function test_pwd_discount_requires_id_details_and_proof_upload_before_applying(): void
    {
        Storage::fake('public');
        $unit = $this->seedUnitAndGcash();
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $pwd = Discount::create([
            'name' => 'PWD Discount',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'min_amount' => 0,
            'requires_id' => true,
            'is_active' => true,
        ]);

        // 1. Missing ID holder name, ID number, and ID photo -> rejected
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => now()->addDays(2)->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561023',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'discount_id' => $pwd->id,
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors(['discount_holder_name', 'discount_id_number', 'discount_proof_image']);

        // 2. With complete ID details and ID proof photo -> succeeds & saves proof
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => now()->addDays(2)->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561024',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'discount_id' => $pwd->id,
                'discount_holder_name' => 'Elena Santos',
                'discount_id_number' => 'PWD-2026-00412',
                'discount_proof_image' => UploadedFile::fake()->image('pwd-id.jpg'),
                'agree_terms' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking = Booking::where('accommodation_unit_id', $unit->id)->latest('id')->firstOrFail();
        // ID-required discounts stay pending (₱0 deducted) until Admin verifies the ID proof.
        $this->assertEquals(0.00, (float) $booking->discount_amount);
        $this->assertEquals(2000.00, (float) $booking->total_amount);
        $this->assertSame('Elena Santos', $booking->discount_holder_name);
        $this->assertSame('PWD-2026-00412', $booking->discount_id_number);
        $this->assertSame('pending', $booking->discount_verification_status);
        $this->assertNotNull($booking->discount_proof_path);
        Storage::disk('public')->assertExists($booking->discount_proof_path);

        // 3. Admin sees the uploaded Discount ID proof on the Payment Detail page
        $this->actingAs($admin)
            ->get(route('payments.show', $booking->payment))
            ->assertOk()
            ->assertSee('Elena Santos')
            ->assertSee('PWD-2026-00412')
            ->assertSee('Open full ID photo');

        // 4. Once Admin approves the ID proof, the 20% PWD discount (₱400) is applied.
        $this->actingAs($admin)
            ->post(route('bookings.discount-verify', $booking), ['decision' => 'approved'])
            ->assertRedirect();
        $booking->refresh();
        $this->assertSame('approved', $booking->discount_verification_status);
        $this->assertEquals(400.00, (float) $booking->discount_amount);
        $this->assertEquals(1600.00, (float) $booking->total_amount);
    }

    public function test_promo_code_discount_requires_matching_code(): void
    {
        Storage::fake('public');
        $unit = $this->seedUnitAndGcash();
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true]);

        $promo = Discount::create([
            'name' => 'Early Bird Promo',
            'code' => 'EARLY10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'applies_to' => 'all',
            'min_amount' => 0,
            'requires_id' => false,
            'is_active' => true,
        ]);

        // Wrong promo code -> rejected
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => now()->addDays(2)->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561025',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'discount_id' => $promo->id,
                'discount_code' => 'WRONGCODE',
                'agree_terms' => '1',
            ])
            ->assertSessionHasErrors('discount_code');

        // Matching promo code -> succeeds with 10% off
        $this->actingAs($guest)
            ->post(route('tourist.bookings.store'), [
                'accommodation_unit_id' => $unit->id,
                'booking_date' => now()->addDay()->toDateString(),
                'check_out_date' => now()->addDays(2)->toDateString(),
                'stay_type' => 'night',
                'guests_count' => 2,
                'payment_method' => 'gcash',
                'payment_plan' => 'full',
                'reference_number' => '9021847561026',
                'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
                'discount_id' => $promo->id,
                'discount_code' => 'EARLY10',
                'agree_terms' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $booking = Booking::where('accommodation_unit_id', $unit->id)->latest('id')->firstOrFail();
        $this->assertEquals(200.00, (float) $booking->discount_amount);
        $this->assertEquals(1800.00, (float) $booking->total_amount);
    }
}
