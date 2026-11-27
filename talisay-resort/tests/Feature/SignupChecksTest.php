<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SignupChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignupChecksTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        SignupChecks::$domainResolver = null;
        parent::tearDown();
    }

    public function test_real_names_pass(): void
    {
        foreach (['Juan', 'Louie Jay', 'Calacat', 'Dela Cruz', 'Ma. Teresa', "O'Neil", 'Santos-Reyes', 'Ng', 'Sy', 'Jhon', 'Mhel', 'Kristine',
            'Dimaculangan', 'Pangilinan', 'Nepomuceno', 'Villanueva', 'Schwarz', 'Dwight', 'Lala', 'Jojo', 'Liberty', 'Glynn', 'Ñoño', 'Bagtas', 'Labtic'] as $name) {
            $this->assertNull(SignupChecks::name($name, 'name'), "{$name} should be accepted");
        }
        $this->assertNull(SignupChecks::name('M.', 'middle name', false, true));
        $this->assertNull(SignupChecks::name('', 'middle name', false, true));
    }

    public function test_made_up_names_are_rejected(): void
    {
        foreach (['ghdyfgdfyuwg', 'asdfgh', 'jsjsjs', 'qwerty', 'Test', 'aaaa', 'Juan123', 'asdasd', 'xzxzxz', 'hjkl', 'bcdfg', 'zxcvbn', 'J', 'hahaha'] as $name) {
            $this->assertNotNull(SignupChecks::name($name, 'first name'), "{$name} should be rejected");
        }
        $this->assertStringContainsString('as it appears on your ID', SignupChecks::name('ghdyfgdfyuwg', 'first name'));
        $this->assertNotNull(SignupChecks::fullName('ghdyfgdfyuwg gadufu'));
        $this->assertNull(SignupChecks::fullName('Ana Cruz'));
    }

    public function test_emails_must_be_able_to_receive_mail(): void
    {
        config(['services.signup.email_dns' => true]);
        SignupChecks::$domainResolver = fn (string $domain) => in_array($domain, ['gmail.com', 'yahoo.com', 'dorsu.edu.ph'], true);

        $this->assertNull(SignupChecks::email('juan.delacruz@gmail.com'));
        $this->assertNull(SignupChecks::email('jnetdio79@gmail.com'));
        $this->assertNull(SignupChecks::email('teacher@dorsu.edu.ph'));
        $this->assertStringContainsString('gmail.com', SignupChecks::email('juan@gmial.com'));
        $this->assertStringContainsString('Temporary', SignupChecks::email('juan@mailinator.com'));
        $this->assertStringContainsString('Gmail', SignupChecks::email('juan1@gmail.com'));
        $this->assertStringContainsString('placeholder', SignupChecks::email('test@yahoo.com'));
        $this->assertStringContainsString('email server', SignupChecks::email('juan@ghdyfgdfyuwg.com'));
        $this->assertNotNull(SignupChecks::email('not-an-email'));

        User::factory()->create(['email' => 'taken.person@gmail.com']);
        $this->assertStringContainsString('already', SignupChecks::email('taken.person@gmail.com'));
    }

    public function test_mobile_numbers_must_be_real_philippine_numbers(): void
    {
        foreach (['09174821937', '0917 482 1937', '+63 917 482 1937', '639058895075', '09631180498', '0813 482 1937'] as $number) {
            $this->assertNull(SignupChecks::phone($number), "{$number} should be accepted");
        }
        foreach (['09170000000', '09171234567', '09999999999', '12345', '0917482193', '09024821937', '0917-abc-1937', '02 8123 4567', '09177777771'] as $number) {
            $this->assertNotNull(SignupChecks::phone($number), "{$number} should be rejected");
        }
        $this->assertSame('09174821937', SignupChecks::normalizePhone('+63 917 482 1937'));
    }

    public function test_website_sign_up_saves_the_full_name_and_number(): void
    {
        $this->post('/register', [
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'email' => 'juan.delacruz@gmail.com',
            'phone' => '+63 917 482 1937',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect();

        $user = User::where('email', 'juan.delacruz@gmail.com')->firstOrFail();
        $this->assertSame('Juan Santos Dela Cruz', $user->name);
        $this->assertSame('09174821937', $user->phone);
    }

    public function test_website_sign_up_rejects_made_up_details(): void
    {
        $this->from('/register')->post('/register', [
            'first_name' => 'ghdyfgdfyuwg',
            'last_name' => 'gadufu',
            'email' => 'abc@gmail.com',
            'phone' => '09170000000',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/register')->assertSessionHasErrors(['first_name', 'email', 'phone']);

        $this->from('/register')->post('/register', [
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan.delacruz@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors(['phone']);

        $this->assertDatabaseMissing('users', ['email' => 'juan.delacruz@gmail.com']);
    }

    public function test_live_check_answers_for_one_field(): void
    {
        $this->postJson('/register/check', ['field' => 'first_name', 'value' => 'ghdyfgdfyuwg'])
            ->assertOk()->assertJsonPath('ok', false);
        $this->postJson('/register/check', ['field' => 'first_name', 'value' => 'Louie Jay'])
            ->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/api/mobile/register/check', ['field' => 'phone', 'value' => '09631180498'])
            ->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/api/mobile/register/check', ['field' => 'email', 'value' => 'juan@gmial.com'])
            ->assertOk()->assertJsonPath('ok', false);
    }

    public function test_field_check_for_other_forms_skips_sign_up_only_rules(): void
    {
        User::factory()->create(['email' => 'taken.person@gmail.com']);

        $this->postJson('/validate/field', ['field' => 'email', 'value' => 'taken.person@gmail.com', 'signup' => 0])
            ->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/validate/field', ['field' => 'email', 'value' => 'taken.person@gmail.com'])
            ->assertOk()->assertJsonPath('ok', false);
        $this->postJson('/validate/field', ['field' => 'phone', 'value' => '(053) 321-4876', 'signup' => 0])
            ->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/validate/field', ['field' => 'guest_phone', 'value' => '0917-000-1111', 'signup' => 0])
            ->assertOk()->assertJsonPath('ok', false);
        $this->postJson('/validate/field', ['field' => 'middle_name', 'value' => '', 'signup' => 0, 'required' => 0])
            ->assertOk()->assertJsonPath('ok', true);

        $message = $this->postJson('/validate/field', ['field' => 'guest_name', 'value' => 'qwerty asdf', 'signup' => 0, 'who' => 'other'])
            ->assertOk()->assertJsonPath('ok', false)->json('message');
        $this->assertStringNotContainsString('your', strtolower($message));
    }

    public function test_profile_changes_get_the_same_checks_but_old_values_are_kept(): void
    {
        $user = User::factory()->create(['role' => 'tourist', 'name' => 'Test Guest', 'email' => 'old.guest@gmail.com', 'phone' => '09170000000']);
        $this->actingAs($user);

        $this->from('/profile')->put('/profile', ['name' => 'Test Guest', 'email' => 'old.guest@gmail.com', 'phone' => '09170000000'])
            ->assertSessionHasNoErrors();

        $this->from('/profile')->put('/profile', ['name' => 'asdfgh qwerty', 'email' => 'test@gmail.com', 'phone' => '09111111111'])
            ->assertSessionHasErrors(['name', 'email', 'phone']);

        $this->from('/profile')->put('/profile', ['name' => 'Maria Santos', 'email' => 'maria.santos@gmail.com', 'phone' => '(053) 321-4876'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Maria Santos', $user->fresh()->name);
    }

    public function test_new_passwords_need_letters_and_numbers_everywhere(): void
    {
        $user = User::factory()->create(['role' => 'tourist', 'password' => bcrypt('oldpass123')]);
        $this->actingAs($user);

        $this->from('/profile')->put('/profile/password', [
            'current_password' => 'oldpass123', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ])->assertSessionHasErrors('password');

        $this->actingAs($user, 'sanctum')->putJson('/api/password', [
            'current_password' => 'oldpass123', 'password' => '12345678', 'password_confirmation' => '12345678',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->from('/profile')->put('/profile/password', [
            'current_password' => 'oldpass123', 'password' => 'newpass456', 'password_confirmation' => 'newpass456',
        ])->assertSessionHasNoErrors();
    }

    public function test_app_profile_update_checks_changed_details(): void
    {
        $user = User::factory()->create(['role' => 'tourist', 'name' => 'Ana Cruz', 'email' => 'ana.cruz.app@gmail.com']);

        $this->actingAs($user, 'sanctum')->putJson('/api/profile', ['name' => 'zxcvbn qwerty'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($user, 'sanctum')->putJson('/api/profile', ['phone' => '09999999999'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->actingAs($user, 'sanctum')->putJson('/api/profile', ['name' => 'Ana Reyes Cruz', 'phone' => '0917 482 1937'])
            ->assertOk();
    }

    public function test_every_layout_loads_the_automatic_checker(): void
    {
        $this->get('/login')->assertSee('js/auto-validate.js', false);
        $this->get('/register')->assertSee('data-auto-validate="off"', false);
    }

    public function test_register_page_shows_middle_name_and_locked_confirm_password(): void
    {
        $this->get('/register')->assertOk()
            ->assertSee('id="middle_name"', false)
            ->assertSee('Type your password above first')
            ->assertSee('Fill in your password first');
    }

    public function test_app_sign_up_accepts_split_names(): void
    {
        $this->postJson('/api/mobile/register', [
            'first_name' => 'Ana',
            'middle_name' => '',
            'last_name' => 'Cruz',
            'email' => 'ana.cruz.mobile@gmail.com',
            'phone' => '0917 482 1937',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();
        $this->assertSame('Ana Cruz', User::where('email', 'ana.cruz.mobile@gmail.com')->value('name'));

        $this->postJson('/api/mobile/register', [
            'first_name' => 'qwerty',
            'last_name' => 'Cruz',
            'email' => 'other.person@gmail.com',
            'phone' => '0917 482 1938',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['first_name']);
    }
}
