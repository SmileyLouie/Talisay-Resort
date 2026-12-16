<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SystemSettingsUserAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\SeparatePortals::class);
    }

    public function test_admin_can_view_user_accounts_under_system_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Boss', 'email' => 'adminboss@talisay.com']);
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Staff Maria', 'email' => 'staffmaria@talisay.com']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Guest Juan', 'email' => 'guestjuan@talisay.com']);

        $response = $this->actingAs($admin)->get(route('maintenance.section', 'accounts'));

        $response->assertOk();
        $response->assertViewIs('maintenance.index');
        $response->assertSee('User accounts');
        $response->assertSee('talisaySidebar', false);
        $response->assertSee('sidebar-is-closed', false);
        $response->assertSee('Admin Boss');
        $response->assertSee('Staff Maria');
        $response->assertSee('Guest Juan');
        $response->assertSee('accounts');
    }

    public function test_admin_can_filter_users_by_role_and_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Elena Frontdesk', 'email' => 'elena@talisay.com']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Carlos Tourist', 'email' => 'carlos@gmail.com']);

        // Search Elena
        $searchResponse = $this->actingAs($admin)->get(route('maintenance.section', [
            'section' => 'accounts',
            'search'  => 'Elena',
        ]));
        $searchResponse->assertOk();
        $searchResponse->assertSee('Elena Frontdesk');
        $searchResponse->assertDontSee('Carlos Tourist');

        // Filter by role tourist
        $roleResponse = $this->actingAs($admin)->get(route('maintenance.section', [
            'section' => 'accounts',
            'role'    => 'tourist',
        ]));
        $roleResponse->assertOk();
        $roleResponse->assertSee('Carlos Tourist');
        $roleResponse->assertDontSee('Elena Frontdesk');
    }

    public function test_admin_can_toggle_user_active_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'tourist', 'is_active' => true, 'name' => 'Juan Santos']);

        $this->actingAs($admin);

        // Suspend user
        $response = $this->patch(route('users.toggle-status', $guest));
        $response->assertRedirect(route('maintenance.section', 'accounts'));

        $guest->refresh();
        $this->assertFalse($guest->is_active);

        // Reactivate user
        $response2 = $this->patch(route('users.toggle-status', $guest));
        $response2->assertRedirect(route('maintenance.section', 'accounts'));

        $guest->refresh();
        $this->assertTrue($guest->is_active);
    }

    public function test_admin_cannot_deactivate_or_delete_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Main Admin']);
        $this->actingAs($admin);

        // Cannot toggle self
        $toggleResponse = $this->patch(route('users.toggle-status', $admin));
        $toggleResponse->assertSessionHas('error');
        $admin->refresh();
        $this->assertTrue($admin->is_active);

        // Cannot delete self
        $deleteResponse = $this->delete(route('users.destroy', $admin));
        $deleteResponse->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'password' => Hash::make('oldpassword123')]);

        $this->actingAs($admin);

        $response = $this->post(route('users.reset-password', $staff), [
            'password'              => 'newsecurepassword123',
            'password_confirmation' => 'newsecurepassword123',
        ]);

        $response->assertRedirect(route('maintenance.section', 'accounts'));
        $response->assertSessionHas('success');

        $staff->refresh();
        $this->assertTrue(Hash::check('newsecurepassword123', $staff->password));
    }

    public function test_deleting_a_tourist_account_keeps_their_bookings_and_payments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => 'Lena Guest']);
        $unit = \App\Models\AccommodationUnit::create([
            'unit_number' => 'Room 09', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 2, 'price_per_night' => 1000, 'is_available' => true,
        ]);
        $booking = \App\Models\Booking::create([
            'reference_no' => 'TBR-KEEP1', 'booking_type' => 'regular', 'booking_source' => 'online',
            'user_id' => $guest->id, 'accommodation_unit_id' => $unit->id,
            'booking_date' => '2026-12-05', 'check_in_date' => '2026-12-05', 'check_out_date' => '2026-12-06',
            'nights_count' => 1, 'guests_count' => 2, 'status' => 'completed', 'total_amount' => 1000,
        ]);
        $payment = \App\Models\Payment::create([
            'booking_id' => $booking->id, 'amount' => 1000, 'gateway' => 'cash', 'payment_channel' => 'cash',
            'transaction_id' => 'TXN-KEEP1', 'status' => 'success', 'is_cash_on_arrival' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $guest))
            ->assertRedirect(route('maintenance.section', 'accounts'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('users', ['id' => $guest->id]);
        $this->assertFalse(User::withTrashed()->find($guest->id)->is_active);
        $this->assertNotNull($booking->fresh());
        $this->assertNotNull($payment->fresh());
        $this->assertSame('Lena Guest', $booking->fresh()->user->name);

        $this->actingAs($admin)->get(route('maintenance.section', ['section' => 'accounts', 'status' => 'deleted']))
            ->assertOk()->assertSee('Lena Guest')->assertSee('Restore')->assertSee('1 booking');
        $this->actingAs($admin)->get(route('bookings.index', ['search' => 'TBR-KEEP1']))
            ->assertOk()->assertSee('Account deleted')->assertSee('data-account-deleted="1"', false);

        $this->actingAs($admin)->post(route('users.restore', $guest->id))->assertSessionHas('success');
        $restored = User::find($guest->id);
        $this->assertNotNull($restored);
        $this->assertFalse($restored->is_active);
    }

    public function test_admin_booking_list_shows_when_the_guest_agreed_to_the_terms(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);
        $guest = User::factory()->create(['role' => 'tourist']);
        $unit = \App\Models\AccommodationUnit::create([
            'unit_number' => 'Room 10', 'unit_type' => 'room', 'variant' => 'normal',
            'max_occupancy' => 4, 'price_per_night' => 1000, 'is_available' => true,
        ]);

        $this->actingAs($guest)->post('/tourist/bookings', [
            'accommodation_unit_id' => $unit->id,
            'booking_date' => now()->addDays(5)->format('Y-m-d'),
            'check_out_date' => now()->addDays(6)->format('Y-m-d'),
            'guests_count' => 2,
            'payment_method' => 'card',
            'reference_number' => 'CARDREF4242',
            'proof_image' => \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg'),
            'agree_terms' => '1',
        ]);
        $booking = \App\Models\Booking::where('user_id', $guest->id)->firstOrFail();

        $this->assertArrayHasKey($booking->id, \App\Models\Booking::termsAcceptedAt([$booking->id]));
        $this->actingAs($admin)->get(route('bookings.index'))
            ->assertOk()->assertSee('data-terms="'.now()->timezone(config('app.timezone'))->format('m/d/Y'), false);
    }

    public function test_users_index_url_redirects_to_settings_user_accounts_tab(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get('/users');
        $response->assertRedirect(route('maintenance.section', 'accounts'));
    }

    public function test_settings_stays_visible_and_drops_the_master_files_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);

        $response = $this->actingAs($admin)->get(route('settings.index'));

        $response->assertOk();
        $response->assertSee('sidebar-foot', false);
        $response->assertSee('>Settings<', false);
        $response->assertDontSee('System Settings');
        $response->assertDontSee('Master files');
    }

    public function test_settings_opens_as_its_own_screen_without_the_main_sidebar(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);

        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'appearance']))
            ->assertOk()
            ->assertSee('class="focus-page"', false)
            ->assertSee('focusPage: true', false)
            ->assertSee('class="fm-nav-back"', false)
            ->assertSee('Back to dashboard');

        $this->actingAs($admin)->get(route('maintenance.index'))
            ->assertRedirect(route('maintenance.section', 'variants'));
        $this->actingAs($admin)->get(route('maintenance.section', 'variants'))
            ->assertOk()
            ->assertDontSee('class="focus-page"', false)
            ->assertSee('focusPage: false', false);
    }

    public function test_admin_can_edit_policies_hours_and_about_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);

        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'policies']))
            ->assertOk()->assertSee('name="settings[full_refund_hours]"', false)->assertSee('name="settings[resort_policies]"', false);
        $this->actingAs($admin)->get(route('utilities.index', ['tab' => 'hours']))
            ->assertOk()->assertSee('name="settings[closing_time]"', false)->assertSee('name="settings[daily_visitor_cap]"', false);
        $this->actingAs($admin)->get(route('maintenance.section', 'resort'))
            ->assertRedirect(route('utilities.index', ['tab' => 'resort']));
        $this->actingAs($admin)->get(route('maintenance.section', 'rules'))
            ->assertRedirect(route('utilities.index', ['tab' => 'property']));
        $this->actingAs($admin)->get(route('utilities.index', ['tab' => 'resort']))
            ->assertOk()->assertSee('name="settings[public_hotline]"', false)->assertSee('name="settings[about_mission]"', false);

        $this->actingAs($admin)->put(route('settings.save'), ['settings' => [
            'full_refund_hours' => '72', 'late_refund_hours' => '24', 'resort_policies' => 'No pets.',
            'opening_time' => '07:00', 'closing_time' => '20:00', 'about_mission' => 'Clean water for all.',
        ]])->assertSessionHasNoErrors();

        $this->assertSame('72', \App\Models\SystemSetting::get('full_refund_hours'));
        $this->assertSame('20:00', \App\Models\SystemSetting::get('closing_time'));
        $this->get(route('public.about'))->assertSee('Clean water for all.');

        $this->actingAs($admin)->put(route('settings.save'), ['settings' => ['resort_policies' => null, 'about_mission' => null]]);
        $this->assertSame('', \App\Models\SystemSetting::get('resort_policies'));

        $this->actingAs($admin)->put(route('settings.save'), ['settings' => ['opening_time' => '21:00', 'closing_time' => '20:00']])
            ->assertSessionHasErrors('settings.closing_time');
        $this->actingAs($admin)->put(route('settings.save'), ['settings' => ['full_refund_hours' => '24', 'late_refund_hours' => '24']])
            ->assertSessionHasErrors('settings.late_refund_hours');
        $this->assertSame('07:00', \App\Models\SystemSetting::get('opening_time'));
    }

    public function test_appearance_language_applies_across_the_site(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'account_status' => 'active']);

        $page = $this->actingAs($admin)->get(route('settings.index', ['tab' => 'appearance']));
        $page->assertOk();
        $page->assertSee('Appearance');
        $page->assertSee('This browser only.');
        $page->assertSee('id="adminTheme"', false);
        $page->assertSee('name="settings[ui_locale]"', false);
        $page->assertDontSee('name="talisayTheme"', false);

        $saved = $this->actingAs($admin)->put(route('settings.save'), [
            'settings' => ['ui_locale' => 'fil'],
        ]);
        $saved->assertRedirect();

        $ignored = $this->actingAs($admin)->put(route('settings.save'), [
            'settings' => ['ui_locale' => 'xx'],
        ]);
        $ignored->assertRedirect();

        $filipino = $this->actingAs($admin)->get(route('settings.index', ['tab' => 'appearance']));
        $filipino->assertOk();
        $filipino->assertSee('Mga setting');
        $filipino->assertSee('Itsura');
        $filipino->assertSee('Wika');

        auth()->logout();

        $guest = $this->get(route('public.about'));
        $guest->assertOk();
        $guest->assertSee('Mag-log in');
        $guest->assertSee('Mga kuwarto');

        $rooms = $this->actingAs($admin)->get(route('accommodations.index'));
        $rooms->assertOk();
        $rooms->assertSee('Magdagdag ng kuwarto');
        $rooms->assertSee('Bakante');
    }

    public function test_non_admin_cannot_access_settings_user_accounts(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $guest = User::factory()->create(['role' => 'tourist']);

        $staffResponse = $this->actingAs($staff)->get(route('maintenance.section', 'accounts'));
        $staffResponse->assertForbidden();

        $guestResponse = $this->actingAs($guest)->get(route('maintenance.section', 'accounts'));
        $guestResponse->assertForbidden();
    }
}
