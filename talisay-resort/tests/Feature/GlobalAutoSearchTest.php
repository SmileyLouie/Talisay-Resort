<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalAutoSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_global_search_returns_instant_grouped_results_from_single_character(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Tanya Santos', 'email' => 'tanya@example.com']);
        $unit = AccommodationUnit::create([
            'unit_number'     => 'ROOM 99',
            'unit_type'       => 'room',
            'variant'         => 'deluxe',
            'price_per_night' => 2500,
            'max_occupancy'   => 2,
            'status'          => 'available',
        ]);

        $booking = Booking::create([
            'reference_no'          => 'TBR-SEARCH01',
            'user_id'               => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_type'          => 'regular',
            'booking_date'          => now()->addDays(4)->toDateString(),
            'check_out_date'        => now()->addDays(5)->toDateString(),
            'nights_count'          => 1,
            'guests_count'          => 2,
            'subtotal_amount'       => 2500,
            'total_amount'          => 2500,
            'status'                => Booking::STATUS_PAID,
        ]);

        Payment::create([
            'booking_id'     => $booking->id,
            'amount'         => 2500,
            'gateway'        => 'gcash',
            'status'         => 'success',
            'transaction_id' => 'TXN-TANYA99',
            'paid_at'        => now(),
        ]);

        // Single character 't' matches booking ref, payment txn, and guest name immediately
        $res = $this->actingAs($admin)
            ->getJson(route('admin.global-search', ['q' => 't']))
            ->assertOk()
            ->assertJsonStructure([
                'query',
                'total',
                'groups' => [
                    '*' => ['key', 'label', 'icon', 'view_all', 'items'],
                ],
            ]);

        $keys = collect($res->json('groups'))->pluck('key')->all();
        $this->assertContains('bookings', $keys);
        $this->assertContains('payments', $keys);
        $this->assertContains('users', $keys);
        $this->assertGreaterThanOrEqual(3, $res->json('total'));

        // Searching 'ROOM 99' finds the unit
        $this->actingAs($admin)
            ->getJson(route('admin.global-search', ['q' => 'ROOM 99']))
            ->assertOk()
            ->assertJsonFragment(['title' => 'ROOM 99']);
    }

    public function test_tourist_cannot_access_admin_global_search(): void
    {
        $guest = User::factory()->create(['role' => 'tourist']);

        $this->actingAs($guest)
            ->getJson(route('admin.global-search', ['q' => 't']))
            ->assertForbidden();
    }

    public function test_admin_pages_render_with_global_auto_search_widget(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            route('admin.dashboard'),
            route('bookings.index'),
            route('payments.index'),
            route('refunds.index'),
        ] as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk()
                ->assertSee('id="adminGlobalSearchInput"', false)
                ->assertSee('id="adminGlobalSearchDropdown"', false);
        }
    }
}
