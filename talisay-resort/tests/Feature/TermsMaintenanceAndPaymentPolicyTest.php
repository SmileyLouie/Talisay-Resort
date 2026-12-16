<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermsMaintenanceAndPaymentPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_update_and_reset_terms_in_file_maintenance(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // 1. Open File Maintenance -> Terms & Conditions
        $this->actingAs($admin)
            ->get(route('maintenance.section', 'terms'))
            ->assertOk()
            ->assertSee('Terms &amp; Conditions', false)
            ->assertSee('1. Bookings')
            ->assertSee('2. Payments &amp; Downpayment Policy', false)
            ->assertSee('3. Cancellation &amp; Refunds', false)
            ->assertSee('4. Resort Policies')
            ->assertSee('5. Your Information')
            ->assertSee('6. Contact Information');

        // 2. Save custom Terms & Conditions
        $this->actingAs($admin)
            ->post(route('maintenance.terms.save'), [
                'terms_bookings_rules'       => "Custom booking rule alpha.\nCustom booking rule beta.",
                'terms_payments_rules'       => 'All prices are in Philippine pesos (₱) inclusive of resort charges.',
                'down_payment_required'      => '1',
                'down_payment_percent'       => 40,
                'down_payment_policy_title'  => 'Talisay Flexible Downpayment Policy',
                'down_payment_policy_notice' => 'Pay {percent}% now and settle the balance on arrival.',
                'down_payment_balance_rule'  => 'Balance is paid at the front desk.',
                'down_payment_policy_rules'  => "A {percent}% deposit locks your reservation.\nRemaining balance is paid at check-in.",
                'terms_cancellation_rules'   => "Cancel 3 days early for 100% refund.\nNo cancellation on check-in day.",
                'cancellation_policy_note'   => 'Refunds are processed within 3 business days.',
                'resort_policies'            => "No loud music after 10 PM.\nKeep the beach spotless.",
                'terms_privacy_rules'        => 'Your details are used solely to manage your resort stay.',
                'terms_extra'                => 'Management reserves the right to refuse entry for safety violations.',
                'public_hotline'             => '09058895075',
                'contact_email'              => 'jnetdio79@gmail.com',
                'resort_address'             => 'Purok 2, Barangay Maslug, Baybay City, Leyte',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance.section', 'terms'));

        // 3. Verify public /terms reflects all saved sections
        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('Custom booking rule alpha.')
            ->assertSee('Custom booking rule beta.')
            ->assertSee('Talisay Flexible Downpayment Policy')
            ->assertSee('Pay 40% now and settle the balance on arrival.')
            ->assertSee('A 40% deposit locks your reservation.')
            ->assertSee('Cancel 3 days early for 100% refund.')
            ->assertSee('Refunds are processed within 3 business days.')
            ->assertSee('No loud music after 10 PM.')
            ->assertSee('Your details are used solely to manage your resort stay.')
            ->assertSee('Management reserves the right to refuse entry for safety violations.');

        // 4. Reset back to defaults
        $this->actingAs($admin)
            ->post(route('maintenance.terms.reset'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance.section', 'terms'));

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertDontSee('Custom booking rule alpha.')
            ->assertSee('You need a guest account to book.');
    }

    public function test_downpayment_policy_is_moved_to_payment_step_and_removed_from_review_step(): void
    {
        $response = $this->get(route('public.booking'));
        $response->assertOk();

        $html = $response->getContent();

        // Removed from Step 3 (Review)
        $this->assertStringNotContainsString('id="reviewDownBox"', $html);
        $this->assertStringNotContainsString('Downpayment Policy (Before You Pay)', $html);

        // Present inside Step 4 (Payment — after clicking Continue to payment)
        $panel4Pos = strpos($html, 'data-panel="4"');
        $dpCardPos = strpos($html, 'data-dp-card');
        $dpAmtPos = strpos($html, 'js-dp-down-amt');

        $this->assertNotFalse($panel4Pos);
        $this->assertNotFalse($dpCardPos);
        $this->assertNotFalse($dpAmtPos);
        $this->assertGreaterThan($panel4Pos, $dpCardPos);
        $this->assertGreaterThan($panel4Pos, $dpAmtPos);
    }

    public function test_admin_can_view_and_update_downpayment_file_maintenance(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('maintenance.section', 'downpayment'))
            ->assertOk()
            ->assertSee('Down Payment Policy Maintenance')
            ->assertSee('Live Guest Checkout Preview');

        $this->actingAs($admin)
            ->post(route('maintenance.downpayment.save'), [
                'down_payment_required' => '1',
                'down_payment_percent' => 40,
                'down_payment_policy_title' => 'Resort Reservation Downpayment',
                'down_payment_policy_notice' => 'A {percent}% downpayment secures your booking.',
                'down_payment_balance_rule' => 'Remaining 60% balance payable at check-in.',
                'down_payment_policy_rules' => "Pay {percent}% online.\nSettle balance at front desk.",
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('maintenance.section', 'downpayment'));

        $this->get(route('public.terms'))
            ->assertOk()
            ->assertSee('Resort Reservation Downpayment (40%)')
            ->assertSee('A 40% downpayment secures your booking.');
    }
}
