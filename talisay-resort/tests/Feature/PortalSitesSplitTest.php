<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Portal separation must stay enabled for these checks (unlike StaffAdminPortalTest).
 */
class PortalSitesSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_and_staff_sites_use_different_local_addresses(): void
    {
        $this->get('http://127.0.0.1:8001/')
            ->assertOk()
            ->assertSee('Talisay')
            ->assertSee('Smart Tourism')
            ->assertSee('Login')
            ->assertDontSee('btn-landing-register');

        $this->get('http://127.0.0.1:8001/login')
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Staff log in')
            ->assertDontSee('Admin & Staff Log In')
            ->assertDontSee('Email or Staff ID')
            ->assertDontSee('Booking as a guest?');

        $this->get('http://127.0.0.1:8000/login?portal=admin')
            ->assertRedirect('http://127.0.0.1:8001/login');

        $this->get('http://127.0.0.1:8000/login')
            ->assertOk()
            ->assertSee('Log in')
            ->assertSee('Log in – Talisay Beach Resort', false)
            ->assertSee('http://127.0.0.1:8000');

        $this->get('http://127.0.0.1:8000/accommodations')
            ->assertRedirect('http://127.0.0.1:8001/accommodations');
    }
}
