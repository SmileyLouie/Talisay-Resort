<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingsViewModalResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_bookings_page_scripts_execute_cleanly_and_view_booking_opens_modal_with_manifest(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'tourist', 'name' => "O'Brien Family"]);

        $unit = AccommodationUnit::create([
            'unit_number'     => 'COTTAGE 7',
            'unit_type'       => 'cottage',
            'variant'         => 'deluxe',
            'price_per_night' => 3500,
            'max_occupancy'   => 20,
            'status'          => 'available',
        ]);

        $booking = Booking::create([
            'reference_no'          => 'TBR-RESIL01',
            'user_id'               => $guest->id,
            'accommodation_unit_id' => $unit->id,
            'booking_type'          => 'regular',
            'booking_date'          => now()->addDays(4)->toDateString(),
            'check_out_date'        => now()->addDays(5)->toDateString(),
            'nights_count'          => 1,
            'guests_count'          => 2,
            'subtotal_amount'       => 3500,
            'total_amount'          => 3500,
            'status'                => Booking::STATUS_PAID,
            'special_requests'      => "Guest's special note with 'quotes' & \"double quotes\"",
        ]);

        Payment::create([
            'booking_id'     => $booking->id,
            'amount'         => 1750,
            'gateway'        => 'gcash',
            'status'         => 'success',
            'transaction_id' => 'GC-RESIL01',
            'paid_at'        => now(),
        ]);

        BookingGuest::create([
            'booking_id'     => $booking->id,
            'guest_index'    => 1,
            'is_primary'     => true,
            'first_name'     => "Liam",
            'middle_name'    => "D'Arcy",
            'last_name'      => "O'Brien",
            'age'            => 65,
            'guest_category' => BookingGuest::CATEGORY_ADULT,
        ]);

        $secondUnit = AccommodationUnit::create([
            'unit_number' => 'ROOM 4',
            'unit_type' => 'room',
            'variant' => 'normal',
            'price_per_night' => 1500.54,
            'max_occupancy' => 4,
            'is_available' => true,
        ]);
        $lead = $booking->replicate();
        $lead->fill([
            'reference_no' => 'TBR-RESIL02',
            'group_reference_no' => 'TBR-RESIL02',
            'status' => Booking::STATUS_PENDING,
            'guests_count' => 1,
        ])->save();
        $sibling = $lead->replicate();
        $sibling->fill([
            'reference_no' => 'TBR-RESIL03',
            'accommodation_unit_id' => $secondUnit->id,
            'subtotal_amount' => 1500.54,
            'total_amount' => 1500.54,
        ])->save();
        Payment::create([
            'booking_id' => $lead->id,
            'amount' => 2500.27,
            'gateway' => 'gcash',
            'status' => 'pending',
            'proof_path' => 'payments/test-receipt.jpg',
        ]);
        $claim = BookingDiscountClaim::create([
            'booking_id' => $sibling->id,
            'discount_name' => 'Senior Citizen Discount',
            'discount_value' => 20,
            'discount_applies_to' => 'room',
            'holder_name' => 'Casey Ortiz',
            'id_number' => 'QA-ID',
            'status' => BookingDiscountClaim::STATUS_PENDING,
        ]);
        BookingGuest::create([
            'booking_id' => $lead->id,
            'guest_index' => 1,
            'is_primary' => true,
            'first_name' => 'Avery',
            'last_name' => 'Ortiz',
            'guest_category' => BookingGuest::CATEGORY_ADULT,
        ]);
        BookingGuest::create([
            'booking_id' => $sibling->id,
            'guest_index' => 2,
            'first_name' => 'Casey',
            'last_name' => 'Ortiz',
            'guest_category' => BookingGuest::CATEGORY_ADULT,
            'booking_discount_claim_id' => $claim->id,
        ]);

        $html = $this->actingAs($admin)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('id="bookingsDetailModalScript"', false)
            ->assertSee('data-booking-view-btn="1"', false)
            ->getContent();

        // Extract all inline <script> blocks and verify EVERY block has 0 syntax errors
        preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/is', $html, $matches);
        $this->assertNotEmpty($matches[1]);

        $manualJs = '';
        $modalJs = '';
        foreach ($matches[1] as $idx => $js) {
            $tmp = sys_get_temp_dir() . '/phpunit_bookings_js_' . $idx . '.js';
            file_put_contents($tmp, $js);
            $out = [];
            $code = 0;
            exec('node --check ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "Inline script #{$idx} failed syntax check: " . implode("\n", $out));

            if (str_contains($js, 'function calculateManualTotal')) {
                $manualJs = $js;
            }
            if (str_contains($js, 'function viewBooking')) {
                $modalJs = $js;
            }
        }

        $this->assertNotSame('', $manualJs, 'Manual booking script block must be present.');
        $this->assertNotSame('', $modalJs, 'Isolated viewBooking modal script block must be present.');
        $this->assertNotSame($manualJs, $modalJs, 'viewBooking must live in an isolated <script> block separate from Manual Booking JS.');

        // Extract the rendered button attributes (including apostrophes in O'Brien) and run both scripts + viewBooking() in Node VM
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        $xpath = new \DOMXPath($dom);
        $attrs = [];
        foreach (['single' => $booking, 'group' => $lead] as $key => $fixtureBooking) {
            $btnNode = $xpath->query('//button[@data-booking-view-btn="1" and @data-id="'.$fixtureBooking->id.'"]')->item(0);
            $this->assertNotNull($btnNode);
            foreach ($btnNode->attributes as $attr) {
                $attrs[$key][$attr->name] = $attr->value;
            }
        }

        $runnerPath = sys_get_temp_dir() . '/phpunit_run_vb_vm.js';
        $attrsPath = sys_get_temp_dir() . '/phpunit_vb_attrs.json';
        $manualPath = sys_get_temp_dir() . '/phpunit_vb_manual.js';
        $modalPath = sys_get_temp_dir() . '/phpunit_vb_modal.js';
        file_put_contents($attrsPath, json_encode($attrs));
        file_put_contents($manualPath, $manualJs);
        file_put_contents($modalPath, $modalJs);

        file_put_contents($runnerPath, <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const assert = require('node:assert/strict');
const [manualPath, modalPath, attrsPath] = process.argv.slice(2);
const manualJs = fs.readFileSync(manualPath, 'utf8');
const modalJs = fs.readFileSync(modalPath, 'utf8');
const attrs = JSON.parse(fs.readFileSync(attrsPath, 'utf8'));

const elements = {};
function makeEl(id) {
    return {
        id, innerHTML: '', textContent: '', value: '', style: {}, dataset: {},
        classList: { add(){}, remove(){}, toggle(){}, contains(){ return false; } },
        querySelector() { return makeEl('sub'); },
        querySelectorAll() { return []; },
        addEventListener() {},
        setAttribute(k, v) { this[k] = v; },
        getAttribute(k) { return attrs.single[k] ?? null; },
        closest() { return null; }
    };
}
let shownModalId = null;
const sandbox = {
    window: {}, console, setTimeout: () => {}, clearTimeout: () => {}, setInterval: () => {},
    fetch: async () => ({ ok: true, json: async () => ({}) }),
    bootstrap: { Modal: { getOrCreateInstance: (el) => ({ show() { shownModalId = el?.id; } }) } },
    document: {
        body: makeEl('body'),
        addEventListener() {},
        getElementById(id) { if (!elements[id]) elements[id] = makeEl(id); return elements[id]; },
        querySelector(s) { return makeEl(s); },
        querySelectorAll() { return []; },
    }
};
sandbox.window = sandbox;
vm.createContext(sandbox);
// Execute both scripts in order, then invoke window.viewBooking(btn)
vm.runInContext(modalJs, sandbox);
vm.runInContext(manualJs, sandbox);
if (typeof sandbox.window.viewBooking !== 'function') {
    console.error('viewBooking not registered on window');
    process.exit(1);
}
function openDetails(attributes) {
    shownModalId = null;
    sandbox.window.viewBooking({ getAttribute: (name) => attributes[name] ?? null });
    assert.equal(shownModalId, 'bookingDetailModal', attributes['data-ref']);
    return elements.bookingDetailsContent.innerHTML;
}

assert.match(openDetails(attrs.single), /O&#39;Brien/);

const grouped = openDetails(attrs.group);
const [claim] = JSON.parse(attrs.group['data-discount-claims']);
const [, claimant] = JSON.parse(attrs.group['data-guest-manifest']);
assert.equal(claimant.unit_label, 'ROOM 4');
assert.match(grouped, /Casey Ortiz/);
assert.match(grouped, /Accommodation price/);
assert.match(grouped, /Approve Discount/);
assert.match(grouped, /Decline Discount/);
assert.doesNotMatch(grouped, /js-claim-amount-pesos/);
assert.match(grouped, /data-tbr-claim-decline="1"[\s\S]*?hidden/);
assert.match(grouped, /Pending calculation basis review/);
assert.match(grouped, new RegExp('/bookings/' + claim.booking_id + '/discount-claims/' + claim.id + '/verify'));

const approved = {
    ...claim,
    status: 'approved',
    verification_basis: {amount_centavos: 7525, note: 'Documented <eligible> charge'}
};
const shared = { ...claim, guests_count: 2, is_mixed_occupancy: true };
const declined = { ...claim, status: 'rejected' };
const withClaims = (claims) => ({ ...attrs.group, 'data-discount-claims': JSON.stringify(claims) });
const sharedHtml = openDetails(withClaims([shared]));
assert.match(sharedHtml, /Mixed occupancy \(2 guests\).*₱1,500\.54/);
assert.match(sharedHtml, /js-claim-amount-pesos/);
assert.match(sharedHtml, /Calculation Basis Note/);
assert.match(openDetails(withClaims([approved])), /Verified eligible charge:<\/strong> ₱75\.25.*Documented &lt;eligible&gt; charge/);

for (const status of ['pending', 'paid', 'checked_in', 'checked_out', 'completed', 'no_show', 'cancelled', 'expired']) {
    for (const payment of ['unpaid', 'pending_verification', 'partially_paid', 'fully_paid', 'overpaid']) {
        for (const attributes of [attrs.single, withClaims([claim]), withClaims([approved]), withClaims([declined])]) {
            assert.match(openDetails({
                ...attributes,
                'data-status': status,
                'data-reservation-status': status === 'paid' ? 'confirmed' : status,
                'data-payment-status': payment,
                'data-financials': 'null'
            }), /Remaining Balance/);
        }
    }
}
console.log('OK');
NODE);

        $vmOut = [];
        $vmCode = 0;
        exec(
            'node ' . escapeshellarg($runnerPath) . ' ' . escapeshellarg($manualPath) . ' ' . escapeshellarg($modalPath) . ' ' . escapeshellarg($attrsPath) . ' 2>&1',
            $vmOut,
            $vmCode
        );
        $this->assertSame(0, $vmCode, 'Node VM execution failed: ' . implode("\n", $vmOut));
    }
}
