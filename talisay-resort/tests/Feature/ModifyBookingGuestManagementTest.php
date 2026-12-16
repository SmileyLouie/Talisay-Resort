<?php

namespace Tests\Feature;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\BookingGuest;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\TaxConfiguration;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModifyBookingGuestManagementTest extends TestCase
{
    use RefreshDatabase;

    private function enableVatInclusive(): void
    {
        app(TaxConfigurationService::class)->save([
            'tax_name' => 'VAT',
            'registration_type' => TaxConfiguration::TYPE_VAT,
            'pricing_method' => TaxConfiguration::METHOD_INCLUSIVE,
            'vat_rate' => 12,
            'is_active' => true,
            'effective_from' => now()->toDateString(),
        ]);
    }

    private function unit(string $name, int $rate, int $capacity = 2, int $extraCap = 0, ?int $extraMaxAge = null): AccommodationUnit
    {
        return AccommodationUnit::create([
            'unit_number' => $name,
            'unit_type' => 'room',
            'variant' => 'normal',
            'price_per_night' => $rate,
            'max_adults' => $capacity,
            'max_children' => 0,
            'max_occupancy' => $capacity,
            'extra_guest_capacity' => $extraCap,
            'extra_guest_max_age' => $extraMaxAge,
            'is_available' => true,
            'status' => AccommodationUnit::STATUS_AVAILABLE,
        ]);
    }

    public function test_add_accommodation_register_new_guest_with_senior_id_upload_edit_existing_and_preserve_verified_eligibility(): void
    {
        Storage::fake('public');
        $this->enableVatInclusive();
        SystemSetting::set('down_payment_percent', '50');
        SystemSetting::set('modification_fee_percent', '0');

        $guestUser = User::factory()->create(['role' => 'tourist', 'name' => 'Fionn Guest']);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Front Desk']);

        $room2 = $this->unit('ROOM 2', 1500, 2);
        $room4 = $this->unit('ROOM 4', 1500, 2);
        $room20 = $this->unit('ROOM 20', 2000, 2);

        $senior = Discount::create([
            'name' => 'Senior Citizen Discount',
            'type' => 'percent',
            'value' => 20,
            'applies_to' => 'room',
            'requires_id' => true,
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT,
            'is_active' => true,
        ]);

        $checkIn = now('Asia/Manila')->addDays(12)->toDateString();
        $checkOut = now('Asia/Manila')->addDays(13)->toDateString();

        [$lead, $sibling] = app(BookingService::class)->createGroup([$room2, $room4], [
            'user_id' => $guestUser->id,
            'guests_count' => 2,
            'adults' => 2,
            'payment_method' => 'gcash',
            'payment_plan' => 'down',
            'check_in' => $checkIn,
            'check_out' => $checkOut,
        ]);

        $g1 = $lead->guests()->create([
            'guest_index' => 1, 'is_primary' => true, 'first_name' => 'Fionn', 'last_name' => 'Reyes',
            'age' => 28, 'guest_category' => BookingGuest::CATEGORY_ADULT,
        ]);
        $g2 = $sibling->guests()->create([
            'guest_index' => 1, 'is_primary' => false, 'first_name' => 'Lola', 'last_name' => 'Maria',
            'age' => 65, 'guest_category' => BookingGuest::CATEGORY_ADULT,
        ]);
        $existingClaim = $sibling->discountClaims()->create([
            'discount_id' => $senior->id, 'discount_name' => $senior->name, 'discount_value' => 20,
            'discount_applies_to' => 'room', 'holder_name' => 'Lola Maria', 'id_number' => 'OSCA-EXISTING-1',
            'proof_path' => 'discount-proofs/existing-osca.jpg',
        ]);
        $g2->update(['booking_discount_claim_id' => $existingClaim->id, 'discount_id' => $senior->id]);
        app(BookingService::class)->verifyDiscountClaim($existingClaim, 'approved', 'OSCA verified', $admin, 150000);

        $lead->payment->update(['status' => 'success', 'amount' => 750, 'metadata' => array_replace($lead->payment->metadata ?? [], ['amount_collected' => 750, 'payment_plan' => 'down'])]);
        $sibling->payment->update(['status' => 'success', 'amount' => 535.72, 'metadata' => array_replace($sibling->payment->metadata ?? [], ['amount_collected' => 535.72, 'payment_plan' => 'down'])]);
        $lead->update(['status' => Booking::STATUS_PAID]);
        $sibling->update(['status' => Booking::STATUS_PAID]);

        Sanctum::actingAs($guestUser);
        $endpoint = "/api/bookings/{$lead->id}/modify";

        // 1. Adding ROOM 20 with 0 guests assigned is rejected immediately
        $this->postJson("$endpoint/preview", [
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
                ['booking_id' => null, 'unit_id' => $room20->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$g1->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$g2->id, 'unit_id' => $room4->id],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('guest_assignments');

        // 2. New guest under age 60 declaring Senior Citizen discount is rejected immediately
        $this->postJson("$endpoint/preview", [
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
                ['booking_id' => null, 'unit_id' => $room20->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$g1->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$g2->id, 'unit_id' => $room4->id],
                ['guest_key' => 'new:g1', 'unit_id' => $room20->id],
            ],
            'guest_details' => [[
                'guest_key' => 'new:g1',
                'first_name' => 'Pedro', 'middle_name' => 'D', 'last_name' => 'Cruz', 'age' => 45,
                'discount_id' => $senior->id, 'id_number' => 'OSCA-NEW-9001',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('guest_details');

        // 3. Duplicate ID number matching existing verified Senior claim is rejected immediately
        $this->postJson("$endpoint/preview", [
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
                ['booking_id' => null, 'unit_id' => $room20->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$g1->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$g2->id, 'unit_id' => $room4->id],
                ['guest_key' => 'new:g1', 'unit_id' => $room20->id],
            ],
            'guest_details' => [[
                'guest_key' => 'new:g1',
                'first_name' => 'Pedro', 'middle_name' => 'D', 'last_name' => 'Cruz', 'age' => 67,
                'discount_id' => $senior->id, 'id_number' => 'OSCA-EXISTING-1',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('guest_details');

        // 4. Valid preview: adds ROOM 20 + registers new Senior guest (age 67, unique ID) + edits existing guest Fionn
        $validSelection = [
            'accommodations' => [
                ['booking_id' => $lead->id, 'unit_id' => $room2->id],
                ['booking_id' => $sibling->id, 'unit_id' => $room4->id],
                ['booking_id' => null, 'unit_id' => $room20->id],
            ],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$g1->id, 'unit_id' => $room2->id],
                ['guest_key' => 'guest:'.$g2->id, 'unit_id' => $room4->id],
                ['guest_key' => 'new:g1', 'unit_id' => $room20->id],
            ],
            'guest_details' => [
                [
                    'guest_key' => 'guest:'.$g1->id,
                    'first_name' => 'Fionn', 'middle_name' => 'M', 'last_name' => 'Reyes-Updated', 'age' => 29,
                ],
                [
                    'guest_key' => 'new:g1',
                    'first_name' => 'Pedro', 'middle_name' => 'D', 'last_name' => 'Cruz', 'age' => 67,
                    'discount_id' => $senior->id, 'id_number' => 'OSCA-NEW-9001',
                ],
            ],
        ];

        $preview = $this->postJson("$endpoint/preview", $validSelection)
            ->assertOk()
            // Room 2 (1500) + Room 4 (1500, verified senior -> 1071.43) + Room 20 (2000, new senior pending -> not yet deducted)
            ->assertJsonPath('proposed.financials.accommodation_subtotal_centavos', 500000)
            ->assertJsonPath('proposed.financials.tax_exemption_centavos', 16071)
            ->assertJsonPath('proposed.financials.statutory_discount_centavos', 26786)
            ->assertJsonPath('proposed.financials.booking_total_centavos', 457143)
            ->assertJsonCount(1, 'proposed.financials.pending_discounts');

        $token = $preview->json('quote_token');

        // 5. Commit WITHOUT supporting ID photo for newly declared Senior discount is rejected
        $this->postJson($endpoint, $validSelection + ['quote_token' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guest_proofs');

        // 6. Commit WITH supporting ID photo via multipart/form-data stages awaiting_payment
        // Original reservation stays untouched until deposit verification
        $staged = $this->actingAs($guestUser, 'web')
            ->post("/tourist/bookings/{$lead->id}/modify", [
                'accommodations' => json_encode($validSelection['accommodations']),
                'guest_assignments' => json_encode($validSelection['guest_assignments']),
                'guest_details' => json_encode($validSelection['guest_details']),
                'quote_token' => $token,
                'idempotency_key' => 'mod-guest-add-1',
                'guest_proofs' => [
                    'new:g1' => UploadedFile::fake()->image('pedro-osca.jpg'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('status', 'awaiting_payment');

        // Original reservation is NOT mutated yet
        $this->assertCount(2, $lead->fresh()->groupSiblings());
        $this->assertSame('Reyes', $g1->fresh()->last_name);
        $this->assertSame(0, BookingGuest::where('first_name', 'Pedro')->count());

        // 7. Guest submits deposit receipt & Admin verifies deposit -> modification commits atomically!
        $depositPay = Payment::findOrFail($staged->json('payment_id'));
        $this->actingAs($guestUser, 'web')->post(route('tourist.payments.upload-proof', $depositPay), [
            'from' => 'page',
            'amount_sent' => number_format((float) $depositPay->amount, 2, '.', ''),
            'reference_number' => '0123456789123',
            'proof_image' => UploadedFile::fake()->image('deposit-slip.jpg'),
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin, 'web')->post(route('payments.approve', $depositPay))
            ->assertSessionHas('success');

        // Verify committed state: 3 units, edited existing guest, new guest + pending claim with stored proof, existing verified claim preserved!
        $siblings = $lead->fresh()->groupSiblings();
        $this->assertCount(3, $siblings);

        $g1->refresh();
        $this->assertSame('Reyes-Updated', $g1->last_name);
        $this->assertSame('M', $g1->middle_name);
        $this->assertSame(29, (int) $g1->age);

        $existingClaim->refresh();
        $this->assertSame(BookingDiscountClaim::STATUS_APPROVED, $existingClaim->status);
        $this->assertSame('discount-proofs/existing-osca.jpg', $existingClaim->proof_path);

        $room20Booking = $siblings->firstWhere('accommodation_unit_id', $room20->id);
        $this->assertNotNull($room20Booking);
        $this->assertSame(1, (int) $room20Booking->guests_count);

        $pedro = $room20Booking->guests()->where('first_name', 'Pedro')->firstOrFail();
        $this->assertSame('Cruz', $pedro->last_name);
        $this->assertSame(67, (int) $pedro->age);
        $this->assertNotNull($pedro->booking_discount_claim_id);

        $pedroClaim = BookingDiscountClaim::findOrFail($pedro->booking_discount_claim_id);
        $this->assertSame(BookingDiscountClaim::STATUS_PENDING, $pedroClaim->status);
        $this->assertSame('OSCA-NEW-9001', $pedroClaim->id_number);
        $this->assertNotEmpty($pedroClaim->proof_path);
        Storage::disk('public')->assertExists($pedroClaim->proof_path);
    }

    public function test_infant_discount_stacking_and_extra_kid_age_rules_enforced_and_immediate_guest_add_remove_commits(): void
    {
        $guestUser = User::factory()->create(['role' => 'tourist']);
        $room = $this->unit('ROOM 2', 1500, 2, 2, 3); // 2 adults + up to 2 extra kids <= 3 yrs
        $pwd = Discount::create([
            'name' => 'PWD Discount', 'type' => 'percent', 'value' => 20,
            'applies_to' => 'room', 'requires_id' => true,
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT, 'is_active' => true,
        ]);

        $booking = app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guestUser->id,
            'unit' => $room,
            'check_in' => now('Asia/Manila')->addDays(10)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(11)->toDateString(),
            'guests_count' => 2,
            'adults' => 2,
            'payment_method' => 'cash',
        ]);
        $a1 = $booking->guests()->create(['guest_index' => 1, 'is_primary' => true, 'first_name' => 'Ana', 'last_name' => 'Lim', 'age' => 30, 'guest_category' => BookingGuest::CATEGORY_ADULT]);
        $a2 = $booking->guests()->create(['guest_index' => 2, 'is_primary' => false, 'first_name' => 'Ben', 'last_name' => 'Lim', 'age' => 31, 'guest_category' => BookingGuest::CATEGORY_ADULT]);

        Sanctum::actingAs($guestUser);
        $endpoint = "/api/bookings/{$booking->id}/modify";

        // 1. Over-age child (age 7) trying to occupy extra-kid slot (max age 3) is rejected
        $this->postJson("$endpoint/preview", [
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$a1->id, 'unit_id' => $room->id],
                ['guest_key' => 'guest:'.$a2->id, 'unit_id' => $room->id],
                ['guest_key' => 'new:k1', 'unit_id' => $room->id],
            ],
            'guest_details' => [[
                'guest_key' => 'new:k1', 'first_name' => 'Kid', 'last_name' => 'Lim', 'age' => 7,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('guest_assignments');

        // 2. Infant (age 2) declaring a paid discount is rejected
        $this->postJson("$endpoint/preview", [
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$a1->id, 'unit_id' => $room->id],
                ['guest_key' => 'guest:'.$a2->id, 'unit_id' => $room->id],
                ['guest_key' => 'new:k1', 'unit_id' => $room->id],
            ],
            'guest_details' => [[
                'guest_key' => 'new:k1', 'first_name' => 'Baby', 'last_name' => 'Lim', 'age' => 2,
                'discount_id' => $pwd->id, 'id_number' => 'PWD-1234',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('guest_details');

        // 3. Valid: remove Ben, add eligible 2-year-old Baby Lim (no discount) -> commits immediately!
        $payload = [
            'accommodations' => [['booking_id' => $booking->id, 'unit_id' => $room->id]],
            'guest_assignments' => [
                ['guest_key' => 'guest:'.$a1->id, 'unit_id' => $room->id],
                ['guest_key' => 'guest:'.$a2->id, 'unit_id' => null],
                ['guest_key' => 'new:k1', 'unit_id' => $room->id],
            ],
            'guest_details' => [[
                'guest_key' => 'new:k1', 'first_name' => 'Baby', 'last_name' => 'Lim', 'age' => 2,
            ]],
        ];
        $preview = $this->postJson("$endpoint/preview", $payload)->assertOk();
        $this->postJson($endpoint, $payload + ['quote_token' => $preview->json('quote_token')])
            ->assertOk()
            ->assertJsonPath('status', 'committed');

        $booking->refresh();
        $this->assertSame(2, (int) $booking->guests_count);
        $this->assertDatabaseMissing('booking_guests', ['id' => $a2->id]);
        $this->assertDatabaseHas('booking_guests', [
            'booking_id' => $booking->id,
            'first_name' => 'Baby',
            'last_name' => 'Lim',
            'age' => 2,
            'guest_category' => BookingGuest::CATEGORY_INFANT_FREE,
        ]);
    }

    public function test_tourist_bookings_page_renders_fixed_modify_layout_and_guest_management_controls(): void
    {
        $guestUser = User::factory()->create(['role' => 'tourist']);
        $room = $this->unit('ROOM 2', 1500, 2, 1, 3);
        Discount::create([
            'name' => 'Senior Citizen Discount', 'type' => 'percent', 'value' => 20,
            'applies_to' => 'room', 'requires_id' => true,
            'discount_scope' => Discount::SCOPE_PER_ID_SINGLE_UNIT, 'is_active' => true,
        ]);
        app(BookingService::class)->createRegular([
            'booking_source' => 'online',
            'user_id' => $guestUser->id,
            'unit' => $room,
            'check_in' => now('Asia/Manila')->addDays(10)->toDateString(),
            'check_out' => now('Asia/Manila')->addDays(11)->toDateString(),
            'guests_count' => 1,
            'adults' => 1,
            'payment_method' => 'cash',
        ]);

        $response = $this->actingAs($guestUser, 'web')
            ->get(route('tourist.bookings'))
            ->assertOk()
            ->assertSee('data-party-add-guest', false)
            ->assertSee('window.modifyGuestDiscounts', false)
            ->assertSee('data-max-adults="2"', false)
            ->assertSee('data-extra-max-age="3"', false)
            ->assertSee('position: static;', false)
            ->assertDontSee('width: min(18rem, 78vw);', false);

        // Verify booking-change-party.js has valid syntax and no confusing "Replace " label on newly added units
        $jsPath = public_path('js/booking-change-party.js');
        $jsSource = file_get_contents($jsPath);
        $this->assertStringContainsString('Additional Accommodation', $jsSource);
        $this->assertStringContainsString('data-party-add-guest-unit', $jsSource);
        $this->assertStringContainsString('Transferred', $jsSource);
        $this->assertStringContainsString('no document resubmission needed', $jsSource);
        $this->assertStringNotContainsString("'Replace '", $jsSource);

        // Run real Node.js VM check verifying new guest registration, labels, badges, and validation errors
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const code = fs.readFileSync(process.argv[2], 'utf8');
const sandbox = { window: {}, Intl };
vm.runInNewContext(code, sandbox);

const makeNode = () => ({ innerHTML: '', textContent: '', hidden: false, disabled: false, focus() {} });
const nodes = {
    '[data-party-stays]': makeNode(),
    '[data-party-add]': makeNode(),
    '[data-party-add-row]': makeNode(),
    '[data-party-guests]': makeNode(),
    '[data-party-guest-count]': makeNode(),
    '[data-party-error]': makeNode(),
};
const root = { querySelector: (sel) => nodes[sel] || null, onchange: null, oninput: null, onclick: null };
const meta = {
    can_change: true, can_add_room: true, stay_type: 'night',
    group_units: [{ booking_id: 1, unit_id: 2, unit_name: 'ROOM 2' }],
    guest_roster: {
        'guest:1': { id: 1, booking_id: 1, unit_id: 2, first_name: 'Lola', last_name: 'Reyes', name: 'Lola Reyes', age: 65, adult: true, claim_id: 9, discount_name: 'Senior Citizen Discount', discount_status: 'approved' },
    },
};
const catalog = [
    { id: 2, name: 'ROOM 2', type: 'room', capacity: 2, max_adults: 2, max_children: 0, extra_capacity: 0, extra_max_age: null, available: true, hourly: false, rate: 1500 },
    { id: 20, name: 'ROOM 20', type: 'room', capacity: 2, max_adults: 2, max_children: 0, extra_capacity: 0, extra_max_age: null, available: true, hourly: false, rate: 2000 },
];
const discounts = [
    { id: 5, name: 'Senior Citizen Discount', formatted_value: '20%', requires_id: true, required_id_label: 'Senior Citizen ID', is_senior: true, is_pwd: false },
];

const editor = sandbox.window.createBookingChangeParty(root, meta, catalog, () => {}, discounts);
assert.strictEqual(editor.error(), '');
assert.match(nodes['[data-party-guests]'].innerHTML, />Existing</);

// Add ROOM 20 -> must NOT say "Replace ROOM 20", must say "Additional Accommodation" & give specific 0-guest error
root.onchange({ target: { dataset: { partyAdd: '' }, value: '20' } });
assert.match(nodes['[data-party-stays]'].innerHTML, /Additional Accommodation/);
assert.doesNotMatch(nodes['[data-party-stays]'].innerHTML, /Replace ROOM 20/);
assert.match(editor.error(), /ROOM 20 has 0 guests assigned/);

// Click "+ Add Guest" on ROOM 20 -> creates new:g1 guest, requires Name & Age
root.onclick({ target: { closest: (sel) => sel.includes('party-add-guest-unit') ? { dataset: { partyAddGuestUnit: '20' } } : null } });
assert.match(nodes['[data-party-guests]'].innerHTML, />New</);
assert.match(editor.error(), /Enter First Name and Last Name/);

// Fill First Name, Last Name, Age=50 and pick Senior -> blocked for age < 60
root.oninput({ target: { tagName: 'INPUT', dataset: { guestKey: 'new:g1', guestField: 'first_name' }, value: 'Pedro' } });
root.oninput({ target: { tagName: 'INPUT', dataset: { guestKey: 'new:g1', guestField: 'last_name' }, value: 'Cruz' } });
root.oninput({ target: { tagName: 'INPUT', dataset: { guestKey: 'new:g1', guestField: 'age' }, value: '50' } });
root.onchange({ target: { tagName: 'SELECT', dataset: { guestKey: 'new:g1', guestField: 'new_discount_id' }, value: '5' } });
assert.match(editor.error(), /requires age 60 or above/);

// Fix Age=67, add ID number, attach ID photo -> error clears completely!
root.onchange({ target: { tagName: 'INPUT', dataset: { guestKey: 'new:g1', guestField: 'age' }, value: '67' } });
assert.match(editor.error(), /Enter the Senior Citizen ID number/);
root.onchange({ target: { tagName: 'INPUT', dataset: { guestKey: 'new:g1', guestField: 'new_id_number' }, value: 'OSCA-9988' } });
assert.match(editor.error(), /Upload a supporting Senior Citizen ID photo/);
root.onchange({ target: { dataset: { guestProof: 'new:g1' }, files: [{ name: 'osca.jpg' }] } });
assert.strictEqual(editor.error(), '');
assert.strictEqual(editor.proofFiles().size, 1);
assert.strictEqual(editor.payload().guest_details.length, 1);
assert.strictEqual(editor.payload().guest_details[0].discount_id, 5);
console.log('OK');
NODE;
        $tmp = tempnam(sys_get_temp_dir(), 'tbr_party_mgmt_vm_').'.js';
        file_put_contents($tmp, $script);
        try {
            $out = [];
            $code = 0;
            exec('node '.escapeshellarg($tmp).' '.escapeshellarg($jsPath).' 2>&1', $out, $code);
            $this->assertSame(0, $code, 'Node VM guest management check failed: '.implode("\n", $out));
        } finally {
            @unlink($tmp);
        }
    }
}
