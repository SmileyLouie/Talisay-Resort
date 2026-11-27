<?php

namespace Tests\Feature;

use App\Models\NotificationModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationPulseTest extends TestCase
{
    use RefreshDatabase;

    public function test_pulse_returns_unread_count_and_recent_items(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'pulse.admin@example.com']);
        NotificationModel::notifyUser($admin->id, 'booking', 'New booking', 'A guest reserved Room 1.', ['booking_id' => 9]);

        $this->actingAs($admin)
            ->getJson(route('notifications.pulse'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', 'New booking')
            ->assertJsonPath('items.0.read', false)
            ->assertJsonPath('items.0.url', route('bookings.index'));
    }

    public function test_pulse_payment_notification_links_to_payment_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'pulse.pay@example.com']);
        NotificationModel::notifyUser($admin->id, 'payment', 'Payment proof', 'Guest uploaded a receipt.', [
            'booking_id' => 3,
            'payment_id' => 12,
            'reference_no' => 'TBR-TEST01',
        ]);

        $this->actingAs($admin)
            ->getJson(route('notifications.pulse'))
            ->assertOk()
            ->assertJsonPath('items.0.url', route('payments.show', 12));
    }

    public function test_guest_my_bookings_page_marks_live_region(): void
    {
        $guest = User::factory()->create(['role' => 'tourist', 'email' => 'pulse.guest@example.com']);

        $this->actingAs($guest)
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('data-live-region="my-bookings"', false)
            ->assertSee('X-Live-Refresh', false);
    }

    public function test_admin_bookings_page_keeps_live_regions(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'pulse.bookings@example.com']);

        $this->actingAs($admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('data-live-region="booking-rows"', false)
            ->assertSee('X-Live-Refresh', false)
            ->assertSee('notifBell', false);
    }
}
