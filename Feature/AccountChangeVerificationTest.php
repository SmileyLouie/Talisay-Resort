<?php

namespace Tests\Feature;

use App\Models\AccountChangeCode;
use App\Models\User;
use App\Notifications\AccountChangeCode as CodeMail;
use App\Notifications\AccountChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountChangeVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function guest(array $extra = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'tourist', 'name' => 'Ana Cruz', 'email' => 'ana.cruz.old@gmail.com', 'phone' => '09170000000', 'password' => bcrypt('oldpass123'),
        ], $extra));
    }

    /** The last code emailed to an address. */
    private function codeSentTo(string $address): string
    {
        $code = null;
        Notification::assertSentOnDemand(CodeMail::class, function (CodeMail $mail, array $channels, AnonymousNotifiable $to) use ($address, &$code) {
            if (($to->routes['mail'] ?? null) !== $address) {
                return false;
            }
            $code = $mail->code;
            return true;
        });

        return $code;
    }

    public function test_a_new_email_is_saved_only_after_the_code_sent_to_it_is_entered(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->from('/profile')->put('/profile', ['name' => 'Ana Reyes Cruz', 'email' => 'ana.cruz.new@gmail.com', 'phone' => '09170000000'])
            ->assertRedirect('/profile')->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('Ana Reyes Cruz', $fresh->name);
        $this->assertSame('ana.cruz.old@gmail.com', $fresh->email);
        $code = $this->codeSentTo('ana.cruz.new@gmail.com');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->get('/profile')->assertOk()
            ->assertSee('Enter the code we emailed you')
            ->assertSee('ana.cruz.new@gmail.com')
            ->assertSee('an**********@gmail.com');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->from('/profile')->post('/profile/verify', ['purpose' => 'contact', 'code' => $wrong])
            ->assertSessionHasErrors('code');
        $this->assertSame('ana.cruz.old@gmail.com', $user->fresh()->email);

        $this->from('/profile')->post('/profile/verify', ['purpose' => 'contact', 'code' => $code])
            ->assertRedirect('/profile')->assertSessionHasNoErrors();
        $this->assertSame('ana.cruz.new@gmail.com', $user->fresh()->email);
        $this->assertSame(0, AccountChangeCode::count());
        Notification::assertSentOnDemand(AccountChanged::class, fn ($mail, $channels, $to) => $to->routes['mail'] === 'ana.cruz.old@gmail.com');
    }

    public function test_a_phone_change_sends_the_code_to_the_current_email(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->from('/profile')->put('/profile', ['name' => 'Ana Cruz', 'email' => 'ana.cruz.old@gmail.com', 'phone' => '0917 482 1937'])
            ->assertSessionHasNoErrors();
        $this->assertSame('09170000000', $user->fresh()->phone);

        $code = $this->codeSentTo('ana.cruz.old@gmail.com');
        $this->post('/profile/verify', ['purpose' => 'contact', 'code' => $code])->assertSessionHasNoErrors();
        $this->assertSame('0917 482 1937', $user->fresh()->phone);
    }

    public function test_a_password_change_needs_the_emailed_code(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->from('/profile')->put('/profile/password', [
            'current_password' => 'oldpass123', 'password' => 'newpass456', 'password_confirmation' => 'newpass456',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));

        $code = $this->codeSentTo('ana.cruz.old@gmail.com');
        $this->post('/profile/verify', ['purpose' => 'password', 'code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('newpass456', $user->fresh()->password));
    }

    public function test_five_wrong_codes_cancel_the_change(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->put('/profile', ['name' => 'Ana Cruz', 'email' => 'ana.cruz.new@gmail.com', 'phone' => '09170000000']);
        $code = $this->codeSentTo('ana.cruz.new@gmail.com');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->from('/profile')->post('/profile/verify', ['purpose' => 'contact', 'code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->assertSame(0, AccountChangeCode::count());

        $this->from('/profile')->post('/profile/verify', ['purpose' => 'contact', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('ana.cruz.old@gmail.com', $user->fresh()->email);
    }

    public function test_an_expired_code_does_not_work_and_resend_waits_a_minute(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->put('/profile', ['name' => 'Ana Cruz', 'email' => 'ana.cruz.new@gmail.com', 'phone' => '09170000000']);
        $this->from('/profile')->post('/profile/verify/resend', ['purpose' => 'contact'])->assertSessionHasErrors('code');

        $this->travel(2)->minutes();
        $this->from('/profile')->post('/profile/verify/resend', ['purpose' => 'contact'])->assertSessionHasNoErrors();
        $code = $this->codeSentTo('ana.cruz.new@gmail.com');

        $this->travel(11)->minutes();
        $this->from('/profile')->post('/profile/verify', ['purpose' => 'contact', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('ana.cruz.old@gmail.com', $user->fresh()->email);
    }

    public function test_the_change_can_be_cancelled(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->put('/profile', ['name' => 'Ana Cruz', 'email' => 'ana.cruz.new@gmail.com', 'phone' => '09170000000']);
        $this->from('/profile')->delete('/profile/verify', ['purpose' => 'contact'])->assertSessionHasNoErrors();
        $this->assertSame(0, AccountChangeCode::count());
        $this->get('/profile')->assertDontSee('Enter the code we emailed you');
    }

    public function test_the_admin_profile_page_uses_the_same_codes(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User', 'email' => 'admin.person@gmail.com', 'password' => bcrypt('oldpass123')]);
        $this->actingAs($admin);

        $this->from('/profile')->put('/profile/password', [
            'current_password' => 'oldpass123', 'password' => 'newpass456', 'password_confirmation' => 'newpass456',
        ])->assertSessionHasNoErrors();

        $this->get('/profile')->assertOk()->assertSee('Enter the code we emailed you')->assertSee('To change your password');
        $code = $this->codeSentTo('admin.person@gmail.com');
        $this->post('/profile/verify', ['purpose' => 'password', 'code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('newpass456', $admin->fresh()->password));
    }

    public function test_the_app_api_uses_the_same_codes(): void
    {
        Notification::fake();
        $user = $this->guest();

        $this->actingAs($user, 'sanctum')->putJson('/api/profile', ['name' => 'Ana Cruz', 'email' => 'ana.cruz.new@gmail.com'])
            ->assertOk()
            ->assertJsonPath('verification.purpose', 'contact')
            ->assertJsonPath('verification.new_email', 'ana.cruz.new@gmail.com')
            ->assertJsonPath('user.email', 'ana.cruz.old@gmail.com');

        $code = $this->codeSentTo('ana.cruz.new@gmail.com');
        $this->actingAs($user, 'sanctum')->postJson('/api/profile/verify', ['purpose' => 'contact', 'code' => '12'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->actingAs($user, 'sanctum')->postJson('/api/profile/verify', ['purpose' => 'contact', 'code' => $code])
            ->assertOk()->assertJsonPath('user.email', 'ana.cruz.new@gmail.com');

        $this->actingAs($user, 'sanctum')->putJson('/api/password', [
            'current_password' => 'oldpass123', 'password' => 'newpass456', 'password_confirmation' => 'newpass456',
        ])->assertOk()->assertJsonPath('verification.purpose', 'password');
        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));

        $code = $this->codeSentTo('ana.cruz.new@gmail.com');
        $this->actingAs($user, 'sanctum')->postJson('/api/profile/verify', ['purpose' => 'password', 'code' => $code])->assertOk();
        $this->assertTrue(Hash::check('newpass456', $user->fresh()->password));
    }

    public function test_a_name_only_save_needs_no_code(): void
    {
        Notification::fake();
        $user = $this->guest();
        $this->actingAs($user);

        $this->from('/profile')->put('/profile', ['name' => 'Ana Reyes Cruz', 'email' => 'ana.cruz.old@gmail.com', 'phone' => '09170000000'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Profile updated successfully.');
        Notification::assertNothingSent();
    }
}
