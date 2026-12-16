<?php

namespace Tests\Feature;

use App\Models\NotificationModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notifications_page_lists_all_notifications_paginated_to_8_per_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // Create 12 notifications for this admin (latest first)
        foreach (range(1, 12) as $i) {
            NotificationModel::create([
                'user_id' => $admin->id,
                'type' => $i % 2 === 0 ? 'payment' : 'booking',
                'title' => sprintf('Alert #%02d', $i),
                'message' => "Notification message body {$i}.",
                'read_at' => $i <= 3 ? now()->subHour() : null,
                'created_at' => now()->subMinutes(20 - $i),
                'updated_at' => now()->subMinutes(20 - $i),
            ]);
        }

        // Another user's notification must NOT leak into this admin's list
        NotificationModel::create([
            'user_id' => $other->id,
            'type' => 'system',
            'title' => 'Other Admin Private Alert',
            'message' => 'Should not appear.',
        ]);

        // Page 1: strictly 8 items (Alert #12 down to Alert #05)
        $res1 = $this->actingAs($admin)->get(route('admin.notifications.index'));
        $res1->assertOk()
            ->assertViewHas('notifications', function ($p) {
                $titles = $p->getCollection()->pluck('title')->all();
                return $p->perPage() === 8
                    && $p->count() === 8
                    && $p->total() === 12
                    && $titles[0] === 'Alert #12'
                    && $titles[7] === 'Alert #05'
                    && ! in_array('Alert #04', $titles, true);
            })
            ->assertSee('Showing 1 to 8 of 12 notifications (8 per page)')
            ->assertDontSee('Other Admin Private Alert');

        // Page 2: remaining 4 items (Alert #04 down to Alert #01)
        $res2 = $this->actingAs($admin)->get(route('admin.notifications.index', ['page' => 2]));
        $res2->assertOk()
            ->assertViewHas('notifications', function ($p) {
                $titles = $p->getCollection()->pluck('title')->all();
                return $p->perPage() === 8
                    && $p->count() === 4
                    && $p->total() === 12
                    && $titles === ['Alert #04', 'Alert #03', 'Alert #02', 'Alert #01'];
            })
            ->assertSee('Showing 9 to 12 of 12 notifications (8 per page)');

        // Filter: unread only (9 items -> 8 on page 1)
        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['tab' => 'unread']))
            ->assertOk()
            ->assertViewHas('notifications', fn ($p) => $p->perPage() === 8 && $p->count() === 8 && $p->total() === 9)
            ->assertSee('Showing 1 to 8 of 9 notifications (8 per page)');

        // Filter: payment type only (6 items)
        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['type' => 'payment']))
            ->assertOk()
            ->assertViewHas('notifications', fn ($p) => $p->perPage() === 8 && $p->count() === 6 && $p->total() === 6)
            ->assertSee('Showing 1 to 6 of 6 notifications (8 per page)')
            ->assertSee('Alert #12');
    }

    public function test_admin_can_mark_single_read_mark_all_read_and_delete_notification(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $n1 = NotificationModel::create([
            'user_id' => $admin->id,
            'type' => 'booking',
            'title' => 'First Unread',
            'message' => 'Booking received.',
        ]);
        $n2 = NotificationModel::create([
            'user_id' => $admin->id,
            'type' => 'payment',
            'title' => 'Second Unread',
            'message' => 'Payment submitted.',
        ]);

        // Mark single as read
        $this->actingAs($admin)
            ->post(route('admin.notifications.read', $n1))
            ->assertRedirect();
        $this->assertNotNull($n1->fresh()->read_at);
        $this->assertNull($n2->fresh()->read_at);

        // Mark all as read
        $this->actingAs($admin)
            ->post(route('admin.notifications.read-all'))
            ->assertRedirect();
        $this->assertNotNull($n2->fresh()->read_at);

        // Delete one
        $this->actingAs($admin)
            ->delete(route('admin.notifications.destroy', $n1))
            ->assertRedirect();
        $this->assertDatabaseMissing('notifications_table', ['id' => $n1->id]);
    }
}
