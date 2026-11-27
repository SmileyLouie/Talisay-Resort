<?php

namespace Tests\Feature;

use App\Exceptions\BookingConflictException;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ResortActivity;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GroupBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private AccommodationUnit $room;

    private AccommodationUnit $cottage;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00'));
        $this->guest = User::factory()->create(['role' => 'tourist']);
        $this->room = AccommodationUnit::create([
            'unit_number' => 'Room 01', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 3, 'max_adults' => 2, 'max_children' => 1,
            'price_per_night' => 1000, 'is_available' => true,
        ]);
        $this->cottage = AccommodationUnit::create([
            'unit_number' => 'Cottage 01', 'unit_type' => 'cottage', 'variant' => 'normal',
            'max_occupancy' => 6, 'max_adults' => 4, 'max_children' => 2,
            'price_per_night' => 500, 'is_available' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(array $extra = [])
    {
        return $this->actingAs($this->guest)->post('/tourist/bookings', array_merge([
            'units' => [$this->room->id, $this->cottage->id],
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-07',
            'guests_count' => 5,
            'adults' => 4,
            'children' => 1,
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms' => '1',
        ], $extra));
    }

    public function test_one_checkout_books_several_rooms_and_cottages_with_activities(): void
    {
        $activity = ResortActivity::create([
            'title' => 'Snorkeling', 'price' => 200, 'max_guests' => 6, 'daily_limit' => 10,
            'is_active' => true, 'is_bookable' => true,
        ]);

        $this->book(['activity_ids' => [$activity->id], 'activity_people' => [$activity->id => 3]])->assertRedirect();

        $bookings = Booking::orderBy('id')->get();
        $this->assertCount(2, $bookings);
        [$first, $second] = $bookings;
        $this->assertSame([$this->room->id, $this->cottage->id], $bookings->pluck('accommodation_unit_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([3, 2], $bookings->pluck('guests_count')->map(fn ($n) => (int) $n)->all());
        $this->assertStringStartsWith('Party: 2 adults.', $second->special_requests);
        $this->assertSame(2600.0, (float) $first->total_amount);
        $this->assertSame(1000.0, (float) $second->total_amount);
        $this->assertSame(1, $first->activities()->count());
        $this->assertSame(0, $second->activities()->count());
        $this->assertStringStartsWith('Party: 2 adults, 1 child.', $first->special_requests);
        $this->assertStringContainsString('Booked together with '.$second->reference_no, $first->special_requests);

        $lead = $first->payment;
        $sibling = $second->payment;
        $this->assertSame([$sibling->id], $lead->metadata['group_payment_ids']);
        $this->assertSame($lead->id, $sibling->metadata['paid_with']);
        $this->assertSame([$first->reference_no, $second->reference_no], $lead->metadata['group_refs']);
        $this->assertSame(3600.0, $lead->chargeAmount());
        $this->assertSame($lead->id, $sibling->payer()->id);
    }

    public function test_approving_the_group_payment_confirms_every_booking(): void
    {
        $this->book()->assertRedirect();
        [$lead, $sibling] = Payment::orderBy('id')->get()->all();

        app(BookingService::class)->approvePayment($lead);

        $this->assertSame('success', $sibling->fresh()->status);
        $this->assertSame([Booking::STATUS_PAID, Booking::STATUS_PAID], Booking::orderBy('id')->pluck('status')->all());
    }

    public function test_declining_the_group_payment_cancels_every_booking(): void
    {
        $this->book()->assertRedirect();
        [$lead, $sibling] = Payment::orderBy('id')->get()->all();

        app(BookingService::class)->rejectPayment($lead, false, 'No payment received');

        $this->assertSame('failed', $sibling->fresh()->status);
        $this->assertSame([Booking::STATUS_CANCELLED, Booking::STATUS_CANCELLED], Booking::orderBy('id')->pluck('status')->all());
    }

    public function test_a_cancelled_unit_drops_out_of_the_group_total(): void
    {
        $this->book()->assertRedirect();
        [$lead, $sibling] = Payment::orderBy('id')->get()->all();

        app(BookingService::class)->cancel($sibling->booking, 'Fewer guests');

        $this->assertSame(2000.0, $lead->fresh()->chargeAmount());
    }

    public function test_the_second_unit_sends_the_guest_to_the_group_payment(): void
    {
        $this->book()->assertRedirect();
        [$lead, $sibling] = Payment::orderBy('id')->get()->all();

        $this->actingAs($this->guest)->get(route('tourist.payments.send', $sibling))
            ->assertRedirect(route('tourist.payments.send', $lead));
    }

    public function test_each_unit_needs_an_adult_and_the_party_must_fit(): void
    {
        $this->book(['adults' => 1, 'children' => 0, 'guests_count' => 1])
            ->assertSessionHas('error', 'Each room or cottage needs at least one adult. Add more adults or choose fewer rooms and cottages.');
        $this->book(['adults' => 9, 'children' => 0, 'guests_count' => 9])
            ->assertSessionHas('error', 'These 2 rooms and cottages fit up to 8 adults and 1 child. Choose fewer adults or add another room or cottage.');
        $this->book(['adults' => 6, 'children' => 4, 'guests_count' => 10])
            ->assertSessionHas('error', 'These 2 rooms and cottages fit up to 8 adults and 1 child. Choose fewer children or add another room or cottage.');
        $this->assertSame(0, Booking::count());
    }

    public function test_children_can_use_free_adult_places(): void
    {
        $split = BookingService::splitParty([$this->room, $this->cottage], 2, 5);

        $this->assertSame([[1, 2], [1, 3]], $split);
        $this->expectException(BookingConflictException::class);
        BookingService::splitParty([$this->room], 1, 3);
    }

    public function test_a_single_room_still_books_on_its_own(): void
    {
        $this->actingAs($this->guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $this->room->id,
            'booking_date' => '2026-12-05',
            'check_out_date' => '2026-12-06',
            'guests_count' => 2,
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms' => '1',
        ])->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame($this->room->id, (int) $booking->accommodation_unit_id);
        $this->assertArrayNotHasKey('group_refs', $booking->payment->metadata ?? []);
        $this->assertSame(1000.0, $booking->payment->chargeAmount());
    }
}
