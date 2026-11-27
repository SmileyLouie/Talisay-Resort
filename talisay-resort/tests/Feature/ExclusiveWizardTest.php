<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\ResortActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExclusiveWizardTest extends TestCase
{
    use RefreshDatabase;

    private ResortActivity $snorkel;
    private ResortActivity $kayak;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        ResortActivity::query()->update(['is_active' => false]);
        AccommodationUnit::create([
            'unit_number' => 'ROOM 1', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 3, 'max_adults' => 2, 'max_children' => 1, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        AccommodationUnit::create([
            'unit_number' => 'COTTAGE 1', 'unit_type' => 'cottage', 'variant' => 'normal',
            'max_occupancy' => 6, 'max_adults' => 6, 'max_children' => 0, 'price_per_night' => 500, 'is_available' => true,
        ]);
        $this->snorkel = ResortActivity::create([
            'title' => 'Snorkeling', 'schedule' => 'Daily', 'price' => 300, 'max_guests' => 6,
            'is_active' => true, 'is_bookable' => true,
        ]);
        $this->kayak = ResortActivity::create([
            'title' => 'Kayak', 'schedule' => 'Mornings', 'price' => 100, 'daily_limit' => 30,
            'is_active' => true, 'is_bookable' => true,
        ]);
        ResortActivity::create([
            'title' => 'Sunset viewing', 'price' => 0, 'is_active' => true, 'is_bookable' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('tourist.bookings.special-resort'), $extra + [
            'wizard' => 1, 'all_activities' => 1,
            'check_in_date' => '2026-12-10', 'check_out_date' => '2026-12-12',
            'guests_count' => 20, 'occasion' => 'Wedding or reception',
            'special_requests' => 'Reception dinner by the beach at 6 PM.',
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms' => '1',
        ]);
    }

    public function test_the_page_lists_everything_included_and_walks_through_three_steps(): void
    {
        $this->get(route('public.booking.exclusive', ['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 20]))
            ->assertOk()
            ->assertSee('What your exclusive booking includes')
            ->assertSee('Snorkeling')
            ->assertSee('Kayak')
            ->assertDontSee('Sunset viewing')
            ->assertSee('Event Information')
            ->assertSee('Full Total')
            ->assertSee('Your full total')
            ->assertSee('name="all_activities" value="1"', false)
            ->assertSee('₱3,000.00', false)
            ->assertSee('for <strong>free</strong>', false)
            ->assertSee('All 2 activities are included for free')
            ->assertDontSee('id="reviewActs"', false)
            ->assertDontSee('data-ex-acts-total', false);
    }

    public function test_the_include_sentence_counts_the_current_rooms_cottages_and_activities(): void
    {
        $url = route('public.booking.exclusive', ['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 20]);

        $this->get($url)
            ->assertSee('the <strong>1 room</strong> (ROOM 1)', false)
            ->assertSee('the <strong>1 cottage</strong> (COTTAGE 1)', false)
            ->assertSee('all <strong>2 activities</strong>', false)
            ->assertDontSee('lp-ex-side', false);

        AccommodationUnit::create([
            'unit_number' => 'ROOM 2', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 3, 'max_adults' => 2, 'max_children' => 1, 'price_per_night' => 1000, 'is_available' => true,
        ]);

        $this->get($url)->assertSee('all <strong>2 rooms</strong> (ROOM 1 and ROOM 2)', false);
    }

    public function test_every_bookable_activity_is_booked_for_the_group_for_free(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tourist']));

        $this->request(['activity_ids' => [$this->kayak->id], 'activity_people' => [$this->kayak->id => 1]])
            ->assertSessionHasNoErrors();

        $booking = Booking::where('booking_type', 'special_resort')->firstOrFail();
        $rows = $booking->activities()->get()->keyBy('resort_activity_id');

        $this->assertCount(2, $rows);
        $this->assertSame(6, (int) $rows[$this->snorkel->id]->quantity);
        $this->assertSame(20, (int) $rows[$this->kayak->id]->quantity);
        $this->assertEqualsWithDelta(0, (float) $rows[$this->snorkel->id]->price, 0.01);
        $this->assertEqualsWithDelta(0, (float) $rows[$this->kayak->id]->price, 0.01);
        $this->assertEqualsWithDelta(1500 * 2, (float) $booking->total_amount, 0.01);
        $this->assertEqualsWithDelta(1500 * 2, (float) $booking->payment->metadata['stay_total'], 0.01);
        $this->assertStringStartsWith('Occasion: Wedding or reception', (string) $booking->special_requests);
    }

    public function test_activities_with_few_spots_left_take_only_what_is_free(): void
    {
        $other = Booking::create([
            'reference_no' => 'TBR-TAKEN', 'booking_type' => 'regular', 'booking_source' => 'online',
            'accommodation_unit_id' => AccommodationUnit::first()->id, 'user_id' => User::factory()->create(['role' => 'tourist'])->id,
            'booking_date' => '2026-12-10', 'check_in_date' => '2026-12-10', 'check_out_date' => '2026-12-11',
            'nights_count' => 1, 'guests_count' => 2, 'status' => Booking::STATUS_PAID, 'total_amount' => 1000,
        ]);
        $other->activities()->create(['resort_activity_id' => $this->kayak->id, 'title' => 'Kayak', 'price' => 100, 'quantity' => 25]);

        $plan = app(\App\Services\BookingService::class)->exclusiveActivityPlan(20, '2026-12-10')->keyBy(fn ($row) => $row['activity']->id);

        $this->assertSame(5, $plan[$this->kayak->id]['people']);
        $this->assertSame(6, $plan[$this->snorkel->id]['people']);
    }

    public function test_the_guest_portal_modal_also_gets_every_activity_for_free(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tourist']));

        $this->request(['wizard' => 0, 'all_activities' => 0, 'activity_ids' => [$this->kayak->id], 'activity_people' => [$this->kayak->id => 4]])
            ->assertSessionHasNoErrors();

        $booking = Booking::where('booking_type', 'special_resort')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$this->snorkel->id, $this->kayak->id],
            $booking->activities()->pluck('resort_activity_id')->map(fn ($id) => (int) $id)->all()
        );
        $this->assertEqualsWithDelta(0, (float) $booking->activities()->sum('price'), 0.01);
        $this->assertEqualsWithDelta(1500 * 2, (float) $booking->total_amount, 0.01);
    }

    public function test_the_portal_modal_shows_activities_as_free_instead_of_tick_boxes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tourist']));

        $html = $this->get(route('tourist.bookings'))->assertOk()->getContent();
        $modal = substr($html, strpos($html, 'id="specialBookingModal"'));
        $modal = substr($modal, 0, strpos($modal, '</form>'));

        $this->assertStringContainsString('All 2 activities are free', $modal);
        $this->assertStringNotContainsString('js-activity-addon', $modal);
    }
}
