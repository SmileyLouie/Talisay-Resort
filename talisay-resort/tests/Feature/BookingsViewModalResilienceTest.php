<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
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
            'booking_type'          => 'nightly',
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
        $btnNode = $xpath->query('//button[@data-booking-view-btn="1"]')->item(0);
        $this->assertNotNull($btnNode);

        $attrs = [];
        foreach ($btnNode->attributes as $attr) {
            $attrs[$attr->name] = $attr->value;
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
        getAttribute(k) { return attrs[k] ?? null; },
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
sandbox.window.viewBooking({ getAttribute: (k) => Object.prototype.hasOwnProperty.call(attrs, k) ? attrs[k] : null });
const rendered = elements['bookingDetailsContent']?.innerHTML || '';
if (shownModalId !== 'bookingDetailModal' || !rendered.includes("O&#39;Brien")) {
    console.error('Modal did not render expected guest manifest', { shownModalId, len: rendered.length });
    process.exit(1);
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
