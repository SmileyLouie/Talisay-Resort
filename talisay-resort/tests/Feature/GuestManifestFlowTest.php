<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Discount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuestManifestFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_room_assignments_keep_guests_and_their_claims_together(): void
    {
        Storage::fake('public');
        $booker = User::factory()->create(['role' => 'tourist', 'name' => 'Absent Booker']);
        $units = collect(['A', 'B'])->map(fn ($name) => AccommodationUnit::create([
            'unit_number' => 'Roster '.$name, 'unit_type' => 'room', 'variant' => 'standard',
            'price_per_night' => 1500, 'max_occupancy' => 2, 'is_available' => true,
        ]));
        $senior = Discount::create([
            'name' => 'Senior Citizen Discount', 'type' => 'percent', 'value' => 20,
            'applies_to' => 'room', 'requires_id' => true, 'is_active' => true,
        ]);
        $payload = [
            'units' => $units->pluck('id')->all(),
            'booking_date' => now()->addDays(15)->toDateString(),
            'check_out_date' => now()->addDays(16)->toDateString(),
            'guests_count' => 2, 'adults' => 2, 'children' => 0, 'booker_is_staying' => 0,
            'payment_method' => 'card', 'card_last_four' => '4242', 'agree_terms' => '1',
            'guests' => [
                ['first_name' => 'Mara', 'last_name' => 'Reyes', 'age' => 34, 'assigned_unit_id' => $units[0]->id],
                ['first_name' => 'Lina', 'last_name' => 'Cruz', 'age' => 68, 'assigned_unit_id' => $units[1]->id,
                    'discount_id' => $senior->id, 'id_number' => 'OSCA-123', 'proof_image' => UploadedFile::fake()->image('senior.jpg')],
            ],
        ];

        $this->actingAs($booker)->post(route('tourist.bookings.store'), $payload)->assertSessionHasNoErrors();
        $first = Booking::where('accommodation_unit_id', $units[0]->id)->sole();
        $second = Booking::where('accommodation_unit_id', $units[1]->id)->sole();
        $this->assertSame('Mara', $first->guests()->sole()->first_name);
        $this->assertFalse($first->guests()->sole()->is_primary);
        $this->assertSame(0, $first->discountClaims()->count());
        $guest = $second->guests()->sole();
        $claim = $second->discountClaims()->sole();
        $this->assertSame('Lina', $guest->first_name);
        $this->assertSame($claim->id, $guest->booking_discount_claim_id);
    }

    public function test_guest_can_book_cottage_with_optional_manifest_and_per_guest_discounts(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Maria Clara Santos']);

        $cottage = AccommodationUnit::create([
            'unit_number'     => 'COTTAGE 10',
            'unit_type'       => 'cottage',
            'variant'         => 'deluxe',
            'price_per_night' => 3500,
            'max_occupancy'   => 20,
            'status'          => 'available',
        ]);

        $senior = Discount::create([
            'name'                 => 'Senior Citizen Discount',
            'type'                 => 'percent',
            'value'                => 20,
            'applies_to'           => 'all',
            'discount_scope'       => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'cottage_proportional' => true,
            'requires_id'          => true,
            'is_active'            => true,
        ]);

        $student = Discount::create([
            'name'                 => 'Student Discount',
            'type'                 => 'percent',
            'value'                => 10,
            'applies_to'           => 'all',
            'discount_scope'       => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'cottage_proportional' => true,
            'requires_id'          => true,
            'is_active'            => true,
        ]);

        $checkIn = now()->addDays(6)->toDateString();
        $checkOut = now()->addDays(7)->toDateString();

        $res = $this->actingAs($guest)->post(route('tourist.bookings.store'), [
            'accommodation_unit_id' => $cottage->id,
            'booking_date'          => $checkIn,
            'check_out_date'        => $checkOut,
            'guests_count'          => 20,
            'adults'                => 18,
            'children'              => 2,
            'payment_method'        => 'card',
            'payment_plan'          => 'down',
            'card_last_four'        => '4242',
            'agree_terms'           => '1',
            'guests' => [
                [
                    'first_name'  => 'Maria',
                    'middle_name' => 'Clara',
                    'last_name'   => 'Santos',
                    'age'         => 34,
                ],
                [
                    'first_name'  => 'Elena',
                    'middle_name' => 'Reyes',
                    'last_name'   => 'Santos',
                    'age'         => 68,
                    'discount_id' => $senior->id,
                    'id_number'   => 'OSCA-2026-881',
                    'proof_image' => UploadedFile::fake()->image('lola_osca.jpg'),
                ],
                [
                    'first_name'  => 'Juan',
                    'middle_name' => 'Cruz',
                    'last_name'   => 'Santos',
                    'age'         => 19,
                    'discount_id' => $student->id,
                    'id_number'   => 'STU-2026-441',
                    'proof_image' => UploadedFile::fake()->image('juan_student.jpg'),
                ],
                [
                    'first_name'  => 'Baby Mia',
                    'middle_name' => '',
                    'last_name'   => 'Santos',
                    'age'         => 1,
                ],
                // Optional blank companion row should be ignored without error
                [
                    'first_name'  => '',
                    'middle_name' => '',
                    'last_name'   => '',
                    'age'         => '',
                ],
            ],
        ]);

        $res->assertRedirect();
        $booking = Booking::latest('id')->firstOrFail();

        $this->assertSame(4, $booking->guests()->count());
        $this->assertSame(2, $booking->discountClaims()->count());

        $baby = $booking->guests()->where('first_name', 'Baby Mia')->firstOrFail();
        $this->assertSame(BookingGuest::CATEGORY_INFANT_FREE, $baby->guest_category);

        $lola = $booking->guests()->where('first_name', 'Elena')->firstOrFail();
        $this->assertNotNull($lola->booking_discount_claim_id);
        $this->assertSame('OSCA-2026-881', $lola->discountClaim->id_number);

        // Toggle gate check-in for Lola
        $this->actingAs($admin)
            ->postJson(route('bookings.guests.toggle-checkin', [$booking, $lola]))
            ->assertOk()
            ->assertJson(['ok' => true, 'checked_in' => true, 'checked_in_count' => 1, 'total_count' => 4]);

        // Verify Admin Bookings, Payment Show, Check-ins, and Guest Receipt all render with the manifest
        $this->actingAs($admin)->get(route('bookings.index'))->assertOk()->assertSee('Elena Reyes Santos');
        $this->actingAs($admin)->get(route('payments.show', $booking->payment))->assertOk()->assertSee('Elena Reyes Santos')->assertSee('Baby Mia Santos');
        $this->actingAs($admin)->get(route('bookings.checkins'))->assertOk();
        $this->actingAs($guest)->get(route('tourist.bookings.receipt', $booking))->assertOk()->assertSee('Registered Guest List (4)')->assertSee('Elena Reyes Santos');
    }

    public function test_senior_discount_in_guest_manifest_rejects_age_under_60(): void
    {
        Storage::fake('public');

        $guest = User::factory()->create(['role' => 'tourist']);
        $cottage = AccommodationUnit::create([
            'unit_number'     => 'COTTAGE 11',
            'unit_type'       => 'cottage',
            'variant'         => 'normal',
            'price_per_night' => 2000,
            'max_occupancy'   => 15,
            'status'          => 'available',
        ]);
        $senior = Discount::create([
            'name'        => 'Senior Citizen Discount',
            'type'        => 'percent',
            'value'       => 20,
            'applies_to'  => 'all',
            'requires_id' => true,
            'is_active'   => true,
        ]);

        $this->actingAs($guest)->post(route('tourist.bookings.store'), [
            'accommodation_unit_id' => $cottage->id,
            'booking_date'          => now()->addDays(6)->toDateString(),
            'check_out_date'        => now()->addDays(7)->toDateString(),
            'guests_count'          => 5,
            'adults'                => 5,
            'children'              => 0,
            'payment_method'        => 'card',
            'payment_plan'          => 'down',
            'card_last_four'        => '4242',
            'agree_terms'           => '1',
            'guests' => [[
                'first_name'  => 'Young',
                'last_name'   => 'Guest',
                'age'         => 25,
                'discount_id' => $senior->id,
                'id_number'   => 'OSCA-FAKE',
                'proof_image' => UploadedFile::fake()->image('fake.jpg'),
            ]],
        ])->assertSessionHasErrors('guests.0.age');
    }
}
