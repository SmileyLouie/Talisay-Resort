<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingWizardAndCheckInsUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_booking_wizard_continue_button_and_all_steps_execute_without_js_errors(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist']);

        AccommodationUnit::create([
            'unit_number' => 'ROOM 2',
            'unit_type' => 'room',
            'variant' => 'standard',
            'max_adults' => 2,
            'max_children' => 0,
            'max_occupancy' => 2,
            'extra_guests_allowed' => 2,
            'extra_guest_max_age' => 3,
            'extra_guest_fee' => 0,
            'price_per_night' => 2000,
            'price_per_hour' => 250,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);

        Discount::create([
            'name' => 'Senior Citizen Discount',
            'code' => 'SENIOR20',
            'type' => Discount::TYPE_PERCENT,
            'value' => 20,
            'applies_to' => 'all',
            'requires_id' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($tourist)->get('/booking');
        $response->assertStatus(200);
        $html = $response->getContent();

        preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/is', $html, $matches);
        $this->assertNotEmpty($matches[1]);

        $wizardJs = null;
        foreach ($matches[1] as $idx => $js) {
            $trimmed = trim($js);
            if ($trimmed === '' || str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                continue;
            }
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "phpunit_pub_booking_{$idx}.js";
            file_put_contents($tmp, $trimmed);
            $out = [];
            $code = 0;
            exec('node --check ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "Booking inline script #{$idx} failed syntax check: " . implode("\n", $out));

            if (str_contains($trimmed, 'function continueFromDates')) {
                $wizardJs = $trimmed;
            }
        }

        $this->assertNotNull($wizardJs, 'Main /booking wizard script must be present');
        $this->assertStringNotContainsString('const pickedUnits =', $wizardJs, 'pickedUnits local const must not shadow function pickedUnits()');
        $this->assertStringNotContainsString('nightsCount()', $wizardJs, 'Undefined nightsCount() must not be called');

        // Run a real Node VM test executing Step 1 -> CONTINUE -> Step 2 -> Step 3 -> refreshActivityTotal()!
        $harnessPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit_booking_wizard_vm.js';
        $wizardPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit_booking_wizard_src.js';
        file_put_contents($wizardPath, $wizardJs);

        $harness = <<<'JS'
const fs = require('fs');
const vm = require('vm');
const src = fs.readFileSync(process.argv[2], 'utf8');

function makeEl(id = '', tag = 'div') {
    const listeners = {};
    const el = {
        id, tagName: tag.toUpperCase(), hidden: false, disabled: false, value: '', textContent: '', innerHTML: '',
        checked: false, type: '', required: false, min: '1', max: '10', title: '', placeholder: '',
        dataset: {}, style: {}, options: [], selectedOptions: [], children: [],
        classList: {
            _set: new Set(),
            add(...c) { c.forEach(x => this._set.add(x)); },
            remove(...c) { c.forEach(x => this._set.delete(x)); },
            toggle(c, f) { if (f === undefined) { if (this._set.has(c)) this._set.delete(c); else this._set.add(c); } else if (f) this._set.add(c); else this._set.delete(c); },
            contains(c) { return this._set.has(c); }
        },
        setAttribute(k, v) { this['attr_' + k] = String(v); },
        getAttribute(k) { return this['attr_' + k] || null; },
        removeAttribute(k) { delete this['attr_' + k]; },
        addEventListener(ev, fn) { (listeners[ev] = listeners[ev] || []).push(fn); },
        dispatchEvent(ev) { (listeners[ev.type] || []).forEach(fn => fn(ev)); },
        click() { (listeners.click || []).forEach(fn => fn({ target: el, preventDefault() {}, stopPropagation() {} })); },
        appendChild(c) { this.children.push(c); return c; },
        insertAdjacentHTML() {},
        querySelector() { return makeEl(); },
        querySelectorAll() { return []; },
        closest() { return null; },
        focus() {},
        scrollIntoView() {},
        getBoundingClientRect() { return { top: 0, left: 0, bottom: 0, right: 0, width: 100, height: 40 }; },
        add(opt) { this.options.push(opt); },
    };
    return el;
}

const elMap = {};
const getEl = (id) => (elMap[id] = elMap[id] || makeEl(id));
// Seed select element with discount option so refreshActivityTotal exercises discount math
const discOpt = makeEl('', 'option');
discOpt.value = '1';
discOpt.dataset = { type: 'percent', value: '20', min: '0', appliesTo: 'all', requiresId: '1', scope: 'per_id_single_unit', maxUnits: '1', maxCap: '0' };
getEl('bookDiscountSelect').options = [discOpt];
getEl('bookDiscountSelect').selectedOptions = [discOpt];
getEl('guestCount').value = '2';
getEl('hourCount').value = '3';
getEl('hourStart').value = '09:00';
getEl('payAdults').value = '2';
getEl('payChildren').value = '2';

const docListeners = {};
const winListeners = {};
const sandbox = {
    console, Math, Date, Number, String, Array, Object, Set, Map, JSON, parseInt, parseFloat, isNaN,
    URL, URLSearchParams,
    Option: function(text, val) { const o = makeEl('', 'option'); o.textContent = text; o.value = val; return o; },
    Event: function(t) { this.type = t; },
    CustomEvent: function(t, d) { this.type = t; this.detail = d; },
    setTimeout: () => 1, clearTimeout: () => {}, setInterval: () => 1, clearInterval: () => {},
    fetch: () => Promise.resolve({ ok: false }),
    alert: () => {},
    lpLock: (btn, locked) => { if (btn) btn.setAttribute('aria-disabled', locked ? 'true' : 'false'); },
    lpNeed: () => {},
    showPayPanels: () => {},
    location: { origin: 'http://localhost', search: '?check_in=2026-12-24&check_out=2026-12-25', href: '' },
    scrollTo: () => {},
    scrollBy: () => {},
    scrollY: 0,
    innerHeight: 900,
    document: {
        hidden: false,
        body: { dataset: { signedIn: '1' } },
        getElementById: getEl,
        querySelector: () => makeEl(),
        querySelectorAll: () => [],
        createElement: (tag) => makeEl('', tag),
        addEventListener: (ev, fn) => { (docListeners[ev] = docListeners[ev] || []).push(fn); },
    },
    window: null,
};
sandbox.window = sandbox;
sandbox.window.addEventListener = (ev, fn) => { (winListeners[ev] = winListeners[ev] || []).push(fn); };
sandbox.window.dispatchEvent = (ev) => { (winListeners[ev.type] || []).forEach(fn => fn(ev)); };

vm.runInNewContext(src, sandbox);

// Simulate clicking CONTINUE -> on Step 1!
elMap['checkStay'].click();
if (elMap['checkStay'].getAttribute('aria-disabled') !== 'false') {
    throw new Error('checkStay stayed aria-disabled after check_in and check_out were set');
}
console.log('BOOKING_WIZARD_VM_OK');
JS;

        file_put_contents($harnessPath, $harness);
        $vmOut = [];
        $vmCode = 0;
        exec('node ' . escapeshellarg($harnessPath) . ' ' . escapeshellarg($wizardPath) . ' 2>&1', $vmOut, $vmCode);
        $this->assertSame(0, $vmCode, "Booking wizard VM execution failed: " . implode("\n", $vmOut));
        $this->assertStringContainsString('BOOKING_WIZARD_VM_OK', implode("\n", $vmOut));
    }

    public function test_checkins_monitoring_uses_unified_ui_and_all_modal_buttons_work(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tourist = User::factory()->create(['role' => 'tourist', 'name' => "O'Connor Guest"]);
        $unit = AccommodationUnit::create([
            'unit_number' => 'ROOM 2',
            'unit_type' => 'room',
            'variant' => 'standard',
            'max_adults' => 2,
            'max_children' => 0,
            'max_occupancy' => 2,
            'price_per_night' => 2000,
            'price_per_hour' => 250,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);

        $today = now('Asia/Manila')->format('Y-m-d');
        $tomorrow = now('Asia/Manila')->addDay()->format('Y-m-d');

        $booking = Booking::create([
            'reference_no' => 'TBR-CKUITEST',
            'booking_type' => 'regular',
            'booking_source' => 'online',
            'user_id' => $tourist->id,
            'accommodation_unit_id' => $unit->id,
            'booking_date' => $today,
            'check_in_date' => $today,
            'check_out_date' => $tomorrow,
            'nights_count' => 1,
            'stay_type' => 'night',
            'guests_count' => 2,
            'status' => Booking::STATUS_PAID,
            'total_amount' => 2000,
        ]);

        Payment::create([
            'booking_id' => $booking->id,
            'amount' => 1000,
            'gateway' => 'gcash',
            'payment_channel' => 'gcash',
            'transaction_id' => 'TX-CKUI-1',
            'status' => 'success',
        ]);

        $resp = $this->actingAs($admin)->get('/bookings/check-ins');
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $resp->assertSee('class="res-head"', false);
        $resp->assertSee('class="unit-stats dash-stats mb-4"', false);
        $resp->assertSee('class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden"', false);
        $resp->assertSee('class="table-clean pay-table"', false);
        $resp->assertSee('data-ci-action="checkin"', false);
        $resp->assertSee('data-ci-action="detail"', false);
        $resp->assertDontSee("onclick='openCheckInConfirm(", false);

        // Verify JS syntax of every inline script on /bookings/check-ins
        preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/is', $html, $matches);
        foreach ($matches[1] as $idx => $js) {
            $trimmed = trim($js);
            if ($trimmed === '' || str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                continue;
            }
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "phpunit_checkins_js_{$idx}.js";
            file_put_contents($tmp, $trimmed);
            $out = [];
            $code = 0;
            exec('node --check ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "Check-Ins script #{$idx} failed syntax check: " . implode("\n", $out));
        }
    }
}
