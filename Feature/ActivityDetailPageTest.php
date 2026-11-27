<?php

namespace Tests\Feature;

use App\Models\ResortActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityDetailPageTest extends TestCase
{
    use RefreshDatabase;

    private function activity(array $extra = []): ResortActivity
    {
        return ResortActivity::create($extra + [
            'title' => 'Snorkeling', 'description' => 'Guided snorkeling along the shore.',
            'schedule' => 'Daily, 8:00 AM – 4:00 PM', 'duration' => '2 hours', 'meeting_point' => 'Front desk',
            'included' => 'Mask, fins, and a life vest', 'what_to_bring' => 'Swimwear and a towel',
            'price' => 350, 'max_guests' => 6, 'daily_limit' => 20, 'is_active' => true, 'is_bookable' => true,
        ]);
    }

    public function test_activity_page_shows_the_full_details(): void
    {
        $activity = $this->activity();

        $this->get(route('public.activity', $activity))
            ->assertOk()
            ->assertSee('Guided snorkeling along the shore.')
            ->assertSee('2 hours')
            ->assertSee('Front desk')
            ->assertSee('Mask, fins, and a life vest')
            ->assertSee('Swimwear and a towel')
            ->assertSee('Up to 6')
            ->assertSee('20 spots')
            ->assertSee('₱350', false)
            ->assertSee(route('public.booking', ['activity' => $activity->id]), false);
    }

    public function test_activity_lists_link_to_the_details_page(): void
    {
        $activity = $this->activity();
        $url = route('public.activity', $activity);

        $this->get(route('public.activities'))->assertOk()->assertSee($url, false)->assertSee('View details');
        $this->get(route('public.about'))->assertOk()->assertSee($url, false);
        $this->actingAs(User::factory()->create(['role' => 'tourist']))
            ->get(route('tourist.bookings'))->assertOk()->assertSee($url, false);
    }

    public function test_hidden_activities_have_no_page(): void
    {
        $hidden = $this->activity(['title' => 'Island hopping', 'is_active' => false]);

        $this->get(route('public.activity', $hidden))->assertNotFound();
        $this->get('/activities/999')->assertNotFound();
    }

    public function test_info_only_activities_point_guests_to_the_front_desk(): void
    {
        $activity = $this->activity(['title' => 'Sunset watching', 'is_bookable' => false, 'price' => null]);

        $this->get(route('public.activity', $activity))
            ->assertOk()
            ->assertSee('Ask the resort')
            ->assertSee('Included')
            ->assertDontSee(route('public.booking', ['activity' => $activity->id]), false);
    }
}
