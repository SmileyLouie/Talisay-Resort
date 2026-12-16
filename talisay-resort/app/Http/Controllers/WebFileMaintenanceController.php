<?php

namespace App\Http\Controllers;

use App\Models\AmenityItem;
use App\Models\AuditLog;
use App\Models\CancellationPolicyRule;
use App\Models\ChatbotIntent;
use App\Models\Discount;
use App\Models\DiscountVerificationType;
use App\Models\GalleryPhoto;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\StaffPermission;
use App\Models\StaffRole;
use App\Models\SystemSetting;
use App\Models\TourAsset;
use App\Models\UnitVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebFileMaintenanceController extends Controller
{
    public function index()
    {
        return redirect()->route('maintenance.section', 'variants');
    }

    public function section(string $section)
    {
        if ($section === 'gateway') {
            return redirect()->route('maintenance.section', 'payments');
        }
        if ($section === 'activities') {
            return redirect()->route('activities.manage');
        }
        if (in_array($section, ['replies', 'assistant'], true)) {
            return redirect()->route('chatbot.index', ['tab' => $section]);
        }
        if (in_array($section, ['resort', 'rules'], true)) {
            return redirect()->route('utilities.index', ['tab' => $section === 'resort' ? 'resort' : 'property']);
        }

        $recordTabs = [
            'accounts'  => 'users',
        ];

        if (isset($recordTabs[$section])) {
            return view('maintenance.index', $this->counts() + app(WebControllers::class)->settingsViewData(request()) + [
                'section' => $section,
                'onlyTab' => $recordTabs[$section],
                'rows'    => collect(),
            ]);
        }

        if (in_array($section, ['vat', 'discounts'], true)) {
            $taxConfig = app(\App\Services\Tax\TaxConfigurationService::class)->current();
            $taxHistory = \App\Models\TaxConfiguration::query()->with('creator:id,name')->latest('id')->limit(20)->get();
            $vatBookings = \App\Models\Booking::query()
                ->whereNotIn('status', [\App\Models\Booking::STATUS_CANCELLED, \App\Models\Booking::STATUS_EXPIRED])
                ->get(['total_amount', 'taxable_amount', 'tax_amount', 'discount_amount']);
            $vatSummary = [
                'gross' => round((float) $vatBookings->sum('total_amount'), 2),
                'vat_deducted' => round((float) $vatBookings->sum('tax_amount'), 2),
                'net_sales' => round((float) $vatBookings->sum(fn ($b) => (float) ($b->tax_amount > 0 ? $b->taxable_amount : $b->total_amount)), 2),
                'discounts_total' => round((float) $vatBookings->sum('discount_amount'), 2),
                'count' => $vatBookings->count(),
            ];
            $discountRows = $this->rows('discounts');
            $activeTab = ($section === 'discounts' || request()->query('tab') === 'discounts' || session('fm_active_tab') === 'discounts')
                ? 'discounts'
                : 'vat';

            return view('maintenance.index', $this->counts() + [
                'section' => 'vat',
                'activeTab' => $activeTab,
                'rows' => $discountRows,
                'discountRows' => $discountRows,
                'taxConfig' => $taxConfig,
                'taxHistory' => $taxHistory,
                'vatSummary' => $vatSummary,
            ]);
        }

        if ($section === 'exclusive') {
            $copy = \App\Models\Booking::exclusiveCopy();

            return view('maintenance.index', $this->counts() + [
                'section' => 'exclusive',
                'rows' => collect(),
                'exclusiveTitle' => $copy['title'],
                'exclusiveDescription' => $copy['description'],
                'exclusiveInformation' => $copy['information'],
                'exclusiveRate' => \App\Models\SystemSetting::get('exclusive_nightly_rate', ''),
                'exclusiveOccasions' => \App\Models\SystemSetting::get('exclusive_occasions', implode("\n", \App\Models\Booking::EXCLUSIVE_OCCASIONS)),
                'exclusiveComputed' => app(\App\Services\BookingService::class)->exclusiveNightlyRate(),
            ]);
        }

        if ($section === 'downpayment') {
            return view('maintenance.index', $this->counts() + [
                'section'         => 'downpayment',
                'rows'            => collect(),
                'downpaymentData' => [
                    'down_payment_required'          => \App\Support\BookingRules::downPaymentEnabled(),
                    'down_payment_percent'           => \App\Support\BookingRules::downPaymentPercent(),
                    'down_payment_allow_custom'      => \App\Support\BookingRules::downPaymentAllowCustom(),
                    'down_payment_percent_room'      => \App\Support\BookingRules::downPaymentPercentOverride('room'),
                    'down_payment_percent_cottage'   => \App\Support\BookingRules::downPaymentPercentOverride('cottage'),
                    'down_payment_percent_exclusive' => \App\Support\BookingRules::downPaymentPercentOverride('exclusive'),
                    'down_payment_policy_title'      => \App\Support\BookingRules::downPaymentPolicyTitle(),
                    'down_payment_policy_notice'     => \App\Support\BookingRules::downPaymentPolicyNotice(),
                    'down_payment_balance_rule'      => \App\Support\BookingRules::downPaymentBalanceRule(),
                    'down_payment_policy_rules'      => implode("\n", \App\Support\BookingRules::downPaymentPolicyRules()),
                ],
            ]);
        }

        if ($section === 'terms') {
            $methods = PaymentMethod::catalog();
            $paymentNames = $methods->pluck('name')->filter()->values()->all();
            $receiptUpload = $methods->contains(fn ($m) => in_array($m->kind, ['ewallet', 'bank', 'online'], true));

            $termsUpdatedAt = SystemSetting::query()
                ->whereIn('key', [
                    'terms_last_updated', 'terms_bookings_rules', 'terms_payments_rules',
                    'terms_cancellation_rules', 'terms_privacy_rules', 'resort_policies',
                    'cancellation_policy_note', 'terms_extra', 'down_payment_percent',
                    'down_payment_required', 'down_payment_policy_title',
                    'down_payment_policy_notice', 'down_payment_balance_rule',
                    'down_payment_policy_rules',
                ])
                ->max('updated_at');

            return view('maintenance.index', $this->counts() + [
                'section'       => 'terms',
                'rows'          => collect(),
                'termsData'     => [
                    'bookings_rules'         => implode("\n", \App\Support\ResortPolicy::bookingsRules()),
                    'payments_rules'         => implode("\n", \App\Support\ResortPolicy::paymentsRules($paymentNames, $receiptUpload)),
                    'down_payment_required'  => \App\Support\BookingRules::downPaymentEnabled(),
                    'down_payment_percent'   => \App\Support\BookingRules::downPaymentPercent(),
                    'down_payment_title'     => \App\Support\BookingRules::downPaymentPolicyTitle(),
                    'down_payment_notice'    => \App\Support\BookingRules::downPaymentPolicyNotice(),
                    'down_payment_balance'   => \App\Support\BookingRules::downPaymentBalanceRule(),
                    'down_payment_rules'     => implode("\n", \App\Support\BookingRules::downPaymentPolicyRules()),
                    'cancellation_rules'     => implode("\n", \App\Support\ResortPolicy::cancellationRules()),
                    'cancellation_note'      => \App\Support\ResortPolicy::cancellationNote(),
                    'house_rules'            => implode("\n", \App\Support\ResortPolicy::houseRules()),
                    'privacy_rules'          => implode("\n", \App\Support\ResortPolicy::privacyRules()),
                    'terms_extra'            => \App\Support\ResortPolicy::extraTerms(),
                    'public_hotline'         => \App\Support\ResortPolicy::hotline(),
                    'contact_email'          => (string) SystemSetting::get('contact_email', ''),
                    'resort_address'         => (string) SystemSetting::get('resort_address', ''),
                    'opens'                  => \App\Support\BookingRules::display(\App\Support\BookingRules::openingTime()),
                    'closes'                 => \App\Support\BookingRules::display(\App\Support\BookingRules::closingTime()),
                    'updated_at'             => $termsUpdatedAt,
                ],
            ]);
        }

        if ($section === 'policies') {
            $rules = CancellationPolicyRule::ready()
                ? CancellationPolicyRule::query()->orderByDesc('min_days_before')->orderBy('id')->get()
                : collect();

            return view('maintenance.index', $this->counts() + [
                'section'         => 'policies',
                'rows'            => $rules,
                'policySettings'  => [
                    'cancellation_policy_applies_to' => SystemSetting::get('cancellation_policy_applies_to', 'room'),
                    'cancellation_window_days'       => (int) SystemSetting::get('cancellation_window_days', 3),
                    'reschedule_enabled'             => (bool) ((int) SystemSetting::get('reschedule_enabled', 1)),
                    'reschedule_min_days_before'     => (int) SystemSetting::get('reschedule_min_days_before', 3),
                    'reschedule_applies_to'          => SystemSetting::get('reschedule_applies_to', 'room'),
                ],
            ]);
        }

        abort_unless($this->isSection($section), 404);

        return view('maintenance.index', $this->counts() + [
            'section' => $section,
            'rows'    => $this->rows($section),
        ]);
    }

    public function savePolicySettings(Request $request)
    {
        $data = $request->validate([
            'cancellation_policy_applies_to' => 'required|in:room,cottage,both',
            'cancellation_window_days'       => 'required|integer|min:0|max:365',
            'reschedule_enabled'             => 'nullable|boolean',
            'reschedule_min_days_before'     => 'required|integer|min:0|max:365',
            'reschedule_applies_to'          => 'required|in:room,cottage,both',
            'refund_processing_days'         => 'nullable|string|max:80',
            'refund_admin_fee_percent'       => 'nullable|numeric|min:0|max:50',
            'reschedule_fee_percent'         => 'sometimes|required|numeric|min:0|max:100',
            'modification_fee_percent'       => 'sometimes|required|numeric|min:0|max:100',
            'cancellation_fee_percent'       => 'sometimes|required|numeric|min:0|max:100',
            'modification_fee_types'         => 'sometimes|array',
            'modification_fee_types.*'       => 'string|distinct|in:upgrade,downgrade,add_unit,remove_unit,activity',
            'refund_allow_force_majeure'     => 'nullable|boolean',
            'refund_methods_enabled'         => 'nullable|array',
            'refund_methods_enabled.*'       => 'in:gcash,gotyme,bank,cash,resort_credit',
            'max_reschedules_per_booking'    => 'nullable|integer|min:0|max:10',
            'rescheduled_booking_refundable' => 'nullable|boolean',
            'noshow_forfeits_payment'        => 'nullable|boolean',
        ]);

        SystemSetting::set('cancellation_policy_applies_to', $data['cancellation_policy_applies_to']);
        SystemSetting::set('cancellation_window_days', (string) ((int) $data['cancellation_window_days']));
        SystemSetting::set('reschedule_enabled', $request->boolean('reschedule_enabled', true) ? '1' : '0');
        SystemSetting::set('reschedule_min_days_before', (string) ((int) $data['reschedule_min_days_before']));
        SystemSetting::set('reschedule_applies_to', $data['reschedule_applies_to']);
        SystemSetting::set('refund_processing_days', trim((string) ($data['refund_processing_days'] ?? '3–5 business days')) ?: '3–5 business days');
        SystemSetting::set('refund_admin_fee_percent', (string) round((float) ($data['refund_admin_fee_percent'] ?? 0), 2));
        foreach (['reschedule_fee_percent', 'modification_fee_percent', 'cancellation_fee_percent'] as $fee) {
            if (isset($data[$fee])) {
                SystemSetting::set($fee, (string) round((float) $data[$fee], 2));
            }
        }
        if (isset($data['modification_fee_types'])
            || isset($data['modification_fee_percent'], $data['reschedule_fee_percent'], $data['cancellation_fee_percent'])) {
            SystemSetting::set('modification_fee_types', json_encode($data['modification_fee_types'] ?? [], JSON_THROW_ON_ERROR));
        }
        SystemSetting::set('refund_allow_force_majeure', $request->boolean('refund_allow_force_majeure', true) ? '1' : '0');
        SystemSetting::set('max_reschedules_per_booking', (string) ((int) ($data['max_reschedules_per_booking'] ?? 1)));
        SystemSetting::set('rescheduled_booking_refundable', $request->boolean('rescheduled_booking_refundable', false) ? '1' : '0');
        SystemSetting::set('noshow_forfeits_payment', $request->boolean('noshow_forfeits_payment', true) ? '1' : '0');
        $methods = array_values(array_unique((array) ($data['refund_methods_enabled'] ?? [])));
        if ($methods !== []) {
            SystemSetting::set('refund_methods_enabled', implode(',', $methods));
        }

        AuditLog::log('policy_settings_updated', null, null, $data);

        return redirect()
            ->route('maintenance.section', 'policies')
            ->with('success', 'Cancellation, Refund & Reschedule policy settings updated.');
    }

    public function saveDownpayment(Request $request)
    {
        $data = $request->validate([
            'down_payment_required'          => 'nullable|boolean',
            'down_payment_percent'           => 'required|integer|min:0|max:100',
            'down_payment_allow_custom'      => 'nullable|boolean',
            'down_payment_percent_room'      => 'nullable|integer|min:0|max:100',
            'down_payment_percent_cottage'   => 'nullable|integer|min:0|max:100',
            'down_payment_percent_exclusive' => 'nullable|integer|min:0|max:100',
            'down_payment_policy_title'      => 'nullable|string|max:120',
            'down_payment_policy_notice'     => 'nullable|string|max:1000',
            'down_payment_balance_rule'      => 'nullable|string|max:500',
            'down_payment_policy_rules'      => 'nullable|string|max:5000',
        ]);

        SystemSetting::set('down_payment_required', $request->boolean('down_payment_required') ? '1' : '0');
        SystemSetting::set('down_payment_percent', (string) ((int) $data['down_payment_percent']));
        SystemSetting::set('down_payment_allow_custom', $request->boolean('down_payment_allow_custom') ? '1' : '0');

        foreach (['down_payment_percent_room', 'down_payment_percent_cottage', 'down_payment_percent_exclusive'] as $overrideKey) {
            $val = $data[$overrideKey] ?? null;
            if ($val === null || $val === '') {
                SystemSetting::where('key', $overrideKey)->delete();
            } else {
                SystemSetting::set($overrideKey, (string) ((int) $val));
            }
        }

        SystemSetting::set('down_payment_policy_title', trim((string) ($data['down_payment_policy_title'] ?? '')));
        SystemSetting::set('down_payment_policy_notice', trim((string) ($data['down_payment_policy_notice'] ?? '')));
        SystemSetting::set('down_payment_balance_rule', trim((string) ($data['down_payment_balance_rule'] ?? '')));
        SystemSetting::set('down_payment_policy_rules', trim((string) ($data['down_payment_policy_rules'] ?? '')));

        AuditLog::log('downpayment_policy_updated', null, null, [
            'down_payment_required'          => $request->boolean('down_payment_required'),
            'down_payment_percent'           => (int) $data['down_payment_percent'],
            'down_payment_allow_custom'      => $request->boolean('down_payment_allow_custom'),
            'down_payment_percent_room'      => $data['down_payment_percent_room'] ?? null,
            'down_payment_percent_cottage'   => $data['down_payment_percent_cottage'] ?? null,
            'down_payment_percent_exclusive' => $data['down_payment_percent_exclusive'] ?? null,
        ]);

        return redirect()
            ->route('maintenance.section', 'downpayment')
            ->with('success', 'Downpayment policy updated successfully. Changes are now live across Checkout, Terms, and Utilities.');
    }

    public function resetDownpayment()
    {
        foreach ([
            'down_payment_required',
            'down_payment_percent',
            'down_payment_allow_custom',
            'down_payment_percent_room',
            'down_payment_percent_cottage',
            'down_payment_percent_exclusive',
            'down_payment_policy_title',
            'down_payment_policy_notice',
            'down_payment_balance_rule',
            'down_payment_policy_rules',
        ] as $key) {
            SystemSetting::where('key', $key)->delete();
        }

        AuditLog::log('downpayment_policy_reset', null, null, []);

        return redirect()
            ->route('maintenance.section', 'downpayment')
            ->with('success', 'Downpayment policy restored to resort defaults.');
    }

    public function saveTerms(Request $request)
    {
        $data = $request->validate([
            'terms_bookings_rules'      => 'nullable|string|max:5000',
            'terms_payments_rules'      => 'nullable|string|max:5000',
            'down_payment_required'     => 'nullable|boolean',
            'down_payment_percent'      => 'required|integer|min:0|max:100',
            'down_payment_policy_title' => 'nullable|string|max:120',
            'down_payment_policy_notice'=> 'nullable|string|max:1000',
            'down_payment_balance_rule' => 'nullable|string|max:500',
            'down_payment_policy_rules' => 'nullable|string|max:5000',
            'terms_cancellation_rules'  => 'nullable|string|max:5000',
            'cancellation_policy_note'  => 'nullable|string|max:2000',
            'resort_policies'           => 'nullable|string|max:5000',
            'terms_privacy_rules'       => 'nullable|string|max:5000',
            'terms_extra'               => 'nullable|string|max:5000',
            'public_hotline'            => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'contact_email'             => 'nullable|email|max:120',
            'resort_address'            => 'nullable|string|max:255',
        ]);

        $map = [
            'terms_bookings_rules'       => trim((string) ($data['terms_bookings_rules'] ?? '')),
            'terms_payments_rules'       => trim((string) ($data['terms_payments_rules'] ?? '')),
            'down_payment_required'      => $request->boolean('down_payment_required') ? '1' : '0',
            'down_payment_percent'       => (string) ((int) $data['down_payment_percent']),
            'down_payment_policy_title'  => trim((string) ($data['down_payment_policy_title'] ?? '')),
            'down_payment_policy_notice' => trim((string) ($data['down_payment_policy_notice'] ?? '')),
            'down_payment_balance_rule'  => trim((string) ($data['down_payment_balance_rule'] ?? '')),
            'down_payment_policy_rules'  => trim((string) ($data['down_payment_policy_rules'] ?? '')),
            'terms_cancellation_rules'   => trim((string) ($data['terms_cancellation_rules'] ?? '')),
            'cancellation_policy_note'   => trim((string) ($data['cancellation_policy_note'] ?? '')),
            'resort_policies'            => trim((string) ($data['resort_policies'] ?? '')),
            'terms_privacy_rules'        => trim((string) ($data['terms_privacy_rules'] ?? '')),
            'terms_extra'                => trim((string) ($data['terms_extra'] ?? '')),
            'terms_last_updated'         => now('Asia/Manila')->toDateTimeString(),
        ];

        if ($request->exists('public_hotline')) {
            $map['public_hotline'] = trim((string) ($data['public_hotline'] ?? ''));
        }
        if ($request->exists('contact_email') && filled($data['contact_email'] ?? null)) {
            $map['contact_email'] = trim((string) $data['contact_email']);
        }
        if ($request->exists('resort_address') && filled($data['resort_address'] ?? null)) {
            $map['resort_address'] = trim((string) $data['resort_address']);
        }

        foreach ($map as $key => $val) {
            SystemSetting::set($key, $val);
        }

        AuditLog::log('terms_conditions_updated', null, null, ['keys' => array_keys($map)]);

        return redirect()
            ->route('maintenance.section', 'terms')
            ->with('success', 'Terms & Conditions updated successfully. Changes are now live on the Terms & Conditions page.');
    }

    public function resetTerms()
    {
        $resetKeys = [
            'terms_bookings_rules',
            'terms_payments_rules',
            'terms_cancellation_rules',
            'cancellation_policy_note',
            'resort_policies',
            'terms_privacy_rules',
            'terms_extra',
            'down_payment_policy_title',
            'down_payment_policy_notice',
            'down_payment_balance_rule',
            'down_payment_policy_rules',
        ];

        SystemSetting::whereIn('key', $resetKeys)->delete();
        SystemSetting::clearMemo();
        SystemSetting::set('terms_last_updated', now('Asia/Manila')->toDateTimeString());

        AuditLog::log('terms_conditions_reset', null, null, ['keys' => $resetKeys]);

        return redirect()
            ->route('maintenance.section', 'terms')
            ->with('success', 'Terms & Conditions restored to resort defaults.');
    }

    public function store(Request $request, string $section)
    {
        abort_unless($this->isSection($section), 404);
        $data = $this->validated($request, $section);
        $model = $this->model($section)::create($data + $this->uploads($request, $section));
        $this->syncGcashAccount($section, $model);
        AuditLog::log('file_maintenance_created', $model, null, ['section' => $section] + $model->toArray());

        $message = $this->label($section).' added.';
        if ($section === 'payments' && $model->is_active && ! $model->offeredToGuests()) {
            $message .= ' Enter the account number so guests can choose it.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'record' => $model->fresh(),
            ], 201);
        }

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $message);
    }

    public function update(Request $request, string $section, int $id)
    {
        abort_unless($this->isSection($section), 404);
        $row = $this->model($section)::findOrFail($id);
        $data = $this->validated($request, $section, $row);
        $uploads = $this->uploads($request, $section, $row);
        $old = $row->toArray();
        $row->update($data + $uploads);
        $this->syncGcashAccount($section, $row);
        $syncedCount = 0;
        if ($section === 'roles' && $request->boolean('sync_existing_staff', true)) {
            $syncedCount = $this->syncStaffForRole($row, (string) ($old['position'] ?? ''));
        }
        AuditLog::log('file_maintenance_updated', $row, ['section' => $section] + $old, ['section' => $section] + $row->fresh()->toArray());

        $msg = $this->label($section).' updated.';
        if ($syncedCount > 0) {
            $msg .= ' '.$syncedCount.' assigned staff '.($syncedCount === 1 ? 'account was' : 'accounts were').' synced.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok'      => true,
                'message' => $msg,
                'record'  => $row->fresh(),
            ]);
        }

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $msg);
    }

    public function destroy(string $section, int $id)
    {
        abort_unless($this->isSection($section), 404);
        $row = $this->model($section)::findOrFail($id);
        if ($section === 'roles') {
            $assigned = $row->assignedStaffCount();
            if ($assigned > 0) {
                return back()->with('error', "Cannot remove \"{$row->name}\" because {$assigned} staff ".($assigned === 1 ? 'member currently holds' : 'members currently hold').' this job. Reassign them in Staff Role Management first.');
            }
        }
        if ($section !== 'variants' && ($row->is_system ?? false) === true) {
            return back()->with('error', 'Built-in records stay in the system.');
        }
        if ($section === 'activities' && $row->image_path) {
            Storage::disk('public')->delete($row->image_path);
        }

        $reassignedSummary = '';
        if ($section === 'variants') {
            $deletedSlug = (string) $row->slug;
            AuditLog::log('file_maintenance_removed', $row, ['section' => $section] + $row->toArray(), null);
            $row->delete();

            $affectedUnits = \App\Models\AccommodationUnit::query()
                ->where('variant', $deletedSlug)
                ->get();

            if ($affectedUnits->isNotEmpty()) {
                $replacements = [];
                foreach (['room', 'cottage'] as $kind) {
                    $fallback = UnitVariant::query()
                        ->where('is_active', true)
                        ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->first();
                    if (! $fallback) {
                        $fallback = UnitVariant::query()
                            ->where(fn ($q) => $q->where('applies_to', 'both')->orWhere('applies_to', $kind))
                            ->orderBy('sort_order')
                            ->orderBy('id')
                            ->first();
                    }
                    $replacements[$kind] = $fallback;
                }

                $sync = app(\App\Services\SupabaseSyncService::class);
                foreach ($affectedUnits as $unit) {
                    $fallback = $replacements[$unit->unit_type] ?? null;
                    $unit->variant = $fallback ? (string) $fallback->slug : '';
                    $unit->save();
                    try {
                        $sync->pushUnit($unit);
                    } catch (\Throwable) {
                        // Keep local removal working even if Supabase sync is offline.
                    }
                }

                $count = $affectedUnits->count();
                $reassignedSummary = ' '.$count.' '.($count === 1 ? 'unit was' : 'units were').' updated across the system.';
            }

            return redirect()
                ->to($this->listUrl($section))
                ->with('success', $this->label($section).' removed.'.$reassignedSummary);
        }

        AuditLog::log('file_maintenance_removed', $row, ['section' => $section], null);
        $row->delete();

        if (request()->expectsJson()) {
            return response()->json([
                'ok'      => true,
                'message' => $this->label($section).' removed.',
            ]);
        }

        return redirect()
            ->to($this->listUrl($section))
            ->with('success', $this->label($section).' removed.');
    }

    public function installPayments(Request $request)
    {
        $request->validate([
            'codes'   => 'nullable|array|max:100',
            'codes.*' => 'string|max:40',
            'group'   => 'nullable|string|max:40',
        ]);
        $known = collect(PaymentMethod::presets())->keyBy('code');
        $codes = collect($request->input('codes', []));
        if ($request->filled('group')) {
            $group = (string) $request->input('group');
            $codes = $known->filter(fn ($preset) => $preset['group'] === $group)->keys();
        }

        $added = [];
        foreach ($codes as $code) {
            $code = (string) $code;
            $preset = $known->get($code);
            if (! $preset || PaymentMethod::query()->where('code', $code)->exists()) {
                continue;
            }
            $added[] = PaymentMethod::create([
                'code' => $preset['code'],
                'name' => $preset['name'],
                'kind' => $preset['kind'],
                'instructions' => $preset['instructions'],
                'icon' => $preset['icon'],
                'sort_order' => $preset['sort_order'],
                'is_system' => false,
                'is_active' => true,
            ]);
        }

        if ($added === []) {
            return redirect()
                ->route('maintenance.section', 'payments')
                ->with('success', 'Those payments are already in the list.');
        }

        $names = collect($added)->pluck('name')->join(', ');
        $needsAccount = collect($added)->contains(fn (PaymentMethod $row) => ! in_array($row->kind, ['cash', 'card'], true));
        $message = $names.' added.';
        if ($needsAccount) {
            $message .= ' Enter the account number on each one. It appears on every booking form once that number is saved.';
        }

        return redirect()
            ->route('maintenance.section', 'payments')
            ->with('success', $message);
    }

    private function isSection(string $section): bool
    {
        return in_array($section, ['variants', 'payments', 'amenities', 'replies', 'discounts', 'roles', 'verification-types', 'policies'], true);
    }

    private function listUrl(string $section): string
    {
        return $section === 'replies'
            ? route('chatbot.index', ['tab' => 'replies'])
            : route('maintenance.section', $section);
    }

    private function label(string $section): string
    {
        return match ($section) {
            'activities' => 'Activity',
            'variants'   => 'Variant',
            'payments'   => 'Payment method',
            'amenities'  => 'Amenity',
            'discounts'          => 'Discount',
            'roles'              => 'Staff role',
            'verification-types' => 'Verification document',
            'policies'           => 'Cancellation rule',
            'replies'            => 'Chat reply',
            default      => 'Record',
        };
    }

    private function model(string $section): string
    {
        return match ($section) {
            'activities' => ResortActivity::class,
            'variants'   => UnitVariant::class,
            'payments'   => PaymentMethod::class,
            'amenities'  => AmenityItem::class,
            'discounts'          => Discount::class,
            'roles'              => StaffRole::class,
            'verification-types' => DiscountVerificationType::class,
            'policies'           => CancellationPolicyRule::class,
            'replies'            => ChatbotIntent::class,
        };
    }

    private function rows(string $section)
    {
        $query = $this->model($section)::query();
        if ($section === 'replies') {
            return $query->orderBy('category')->orderBy('keyword')->get();
        }
        if ($section === 'variants') {
            return $query->orderByRaw('LOWER(label) ASC')->orderBy('id')->get();
        }
        if ($section === 'amenities') {
            return $query->orderByRaw('LOWER(name) ASC')->get();
        }
        if ($section === 'discounts') {
            return $query->orderByDesc('is_active')->orderByDesc('id')->get();
        }
        if ($section === 'roles') {
            return $query->where('slug', '!=', 'housekeeping')->orderByRaw('LOWER(name) ASC')->orderBy('id')->get();
        }

        return $query->orderBy('sort_order')->orderBy('id')->get();
    }

    private function counts(): array
    {
        return [
            'activityCount' => ResortActivity::query()->count(),
            'variantCount'  => UnitVariant::query()->count(),
            'paymentCount'  => PaymentMethod::query()->count(),
            'amenityCount'  => AmenityItem::query()->count(),
            'discountCount' => Discount::ready() ? Discount::query()->count() : 0,
            'roleCount'     => StaffRole::ready() ? StaffRole::query()->where('slug', '!=', 'housekeeping')->count() : 0,
            'replyCount'    => ChatbotIntent::query()->count(),
            'galleryCount'  => GalleryPhoto::query()->count(),
            'tourCount'     => TourAsset::query()->count(),
            'userCount'     => User::query()->count(),
        ];
    }

    private function validated(Request $request, string $section, $row = null): array
    {
        if ($section === 'activities') {
            $data = $request->validate([
                'title'       => 'required|string|max:80',
                'description' => 'nullable|string|max:500',
                'schedule'    => 'nullable|string|max:120',
                'price'       => 'nullable|numeric|min:0',
                'max_guests'  => 'nullable|integer|min:1|max:500',
                'daily_limit' => 'nullable|integer|min:1|max:5000',
                'icon'        => 'nullable|string|max:40',
                'sort_order'  => 'nullable|integer|min:0',
                'is_active'   => 'nullable|boolean',
                'is_bookable' => 'nullable|boolean',
                'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            ]);
            unset($data['image']);
            $data['max_guests'] = isset($data['max_guests']) ? (int) $data['max_guests'] : null;
            $data['daily_limit'] = isset($data['daily_limit']) ? (int) $data['daily_limit'] : null;
            $data['icon'] = ($data['icon'] ?? null) ?: 'bi-water';
            $data['is_active'] = $request->boolean('is_active', true);
            $data['is_bookable'] = $request->boolean('is_bookable');
            $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

            return $data;
        }

        if ($section === 'variants') {
            $request->merge([
                'label' => trim((string) $request->input('label')),
            ]);
            $slugRule = Rule::unique('unit_variants', 'slug');
            if ($row) {
                $slugRule->ignore($row->id);
            }
            $data = $request->validate([
                'label'      => [
                    'required',
                    'string',
                    'max:80',
                    function (string $attribute, mixed $value, \Closure $fail) use ($row) {
                        $normalized = mb_strtolower(trim((string) $value));
                        $exists = UnitVariant::query()
                            ->whereRaw('LOWER(TRIM(label)) = ?', [$normalized])
                            ->when($row, fn ($q) => $q->whereKeyNot($row->id))
                            ->exists();
                        if ($exists) {
                            $fail('This variant already exists. Duplicate entries are not allowed.');
                        }
                    },
                ],
                'slug'       => ['nullable', 'string', 'max:40', 'alpha_dash', $slugRule],
                'applies_to' => 'required|in:room,cottage,both',
                'price_per_night' => 'nullable|numeric|min:0|max:1000000',
                'is_deluxe'  => 'nullable|boolean',
                'sort_order' => 'nullable|integer|min:0',
                'is_active'  => 'nullable|boolean',
            ]);
            if ($row?->is_system || ($row && ! $request->filled('slug'))) {
                $data['slug'] = $row->slug;
            } else {
                $base = Str::slug((string) (($data['slug'] ?? null) ?: $data['label'])) ?: 'variant';
                $slug = $base;
                $n = 2;
                while (UnitVariant::query()->where('slug', $slug)->when($row, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                    $slug = $base.'-'.$n;
                    $n++;
                }
                $data['slug'] = $slug;
            }
            $data['price_per_night'] = ($data['price_per_night'] ?? '') === '' ? null : $data['price_per_night'];
            $data['is_deluxe'] = $request->exists('is_deluxe')
                ? $request->boolean('is_deluxe')
                : (bool) ($row->is_deluxe ?? false);
            $data['is_active'] = $request->boolean('is_active', true);
            $data['sort_order'] = $request->exists('sort_order')
                ? (int) $request->input('sort_order')
                : (int) ($row->sort_order ?? ((int) UnitVariant::query()->max('sort_order') + 1));

            return $data;
        }

        if ($section === 'payments') {
            $codeRule = Rule::unique('payment_methods', 'code');
            if ($row) {
                $codeRule->ignore($row->id);
            }
            $data = $request->validate([
                'name'            => 'required|string|max:80',
                'code'            => ['nullable', 'string', 'max:40', 'alpha_dash', $codeRule],
                'kind'            => $row?->is_system ? 'nullable' : 'required|in:cash,ewallet,bank,card,online',
                'instructions'    => 'nullable|string|max:400',
                'account_name'    => 'nullable|string|max:80',
                'account_number'  => 'nullable|string|max:40',
                'icon'            => 'nullable|string|max:40',
                'sort_order'      => 'nullable|integer|min:0',
                'is_active'       => 'nullable|boolean',
                'qr_image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
                'remove_qr'       => 'nullable|boolean',
            ]);
            unset($data['qr_image'], $data['remove_qr']);
            if ($row?->is_system) {
                $data['code'] = $row->code;
                $data['kind'] = $row->kind;
            } elseif ($row && ! $request->filled('code')) {
                $data['code'] = $row->code;
            } else {
                $base = Str::slug(($data['code'] ?? null) ?: $data['name'], '_') ?: 'method';
                $code = $base;
                $n = 2;
                while (PaymentMethod::query()->where('code', $code)->when($row, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                    $code = $base.'_'.$n;
                    $n++;
                }
                $data['code'] = $code;
            }
            $data['is_active'] = $request->boolean('is_active', true);
            $data['sort_order'] = $request->exists('sort_order')
                ? (int) $request->input('sort_order')
                : (int) ($row->sort_order ?? 0);
            $data['icon'] = ($data['icon'] ?? null) ?: match ($data['kind']) {
                'cash' => 'bi-cash-stack',
                'card' => 'bi-credit-card-fill',
                'bank' => 'bi-bank',
                'online' => 'bi-globe2',
                default => 'bi-phone-fill',
            };

            return $data;
        }

        if ($section === 'discounts') {
            $codeInput = strtoupper(trim((string) $request->input('code', '')));
            $rawName = trim((string) $request->input('name', ''));
            if ($rawName === '__custom__') {
                $rawName = trim((string) $request->input('custom_name', ''));
            }
            $request->merge([
                'name' => $rawName,
                'code' => $codeInput !== '' ? $codeInput : null,
            ]);
            $codeRule = Rule::unique('discounts', 'code');
            if ($row) {
                $codeRule->ignore($row->id);
            }
            $data = $request->validate([
                'name'        => ['required', 'string', 'min:2', 'max:120'],
                'code'        => ['nullable', 'string', 'max:40', 'alpha_dash', $codeRule],
                'type'        => 'required|in:percent,fixed',
                'value'       => ['required', 'numeric', 'min:0.01', $request->input('type') === 'percent' ? 'max:100' : 'max:1000000'],
                'applies_to'          => 'required|in:all,room,cottage,activity',
                'discount_scope'      => 'nullable|in:entire_booking,per_id_single_unit,per_eligible_guest_share',
                'max_units_per_id'    => 'nullable|integer|min:1|max:20',
                'max_discount_amount'  => 'nullable|numeric|min:0|max:1000000',
                'cottage_proportional' => 'nullable|boolean',
                'min_amount'           => 'nullable|numeric|min:0|max:10000000',
                'max_bookings'        => 'nullable|integer|min:0|max:100000',
                'valid_from'          => 'nullable|date',
                'valid_until'         => 'nullable|date|after_or_equal:valid_from',
                'requires_id'         => 'nullable|boolean',
                'description'         => 'nullable|string|max:500',
                'is_active'           => 'nullable|boolean',
            ]);
            $data['min_amount'] = (float) ($data['min_amount'] ?? 0);
            $maxBookingsRaw = $data['max_bookings'] ?? null;
            $data['max_bookings'] = ($maxBookingsRaw !== null && (int) $maxBookingsRaw > 0) ? (int) $maxBookingsRaw : null;
            $data['requires_id'] = $request->boolean('requires_id');
            $data['required_verification_ids'] = Discount::resolveAutomaticVerificationIds((string) $data['name'], $data['requires_id']);
            $data['discount_scope'] = filled($data['discount_scope'] ?? null)
                ? (string) $data['discount_scope']
                : ($data['requires_id'] ? Discount::SCOPE_PER_ID_SINGLE_UNIT : Discount::SCOPE_ENTIRE_BOOKING);
            $data['max_units_per_id'] = max(1, (int) ($data['max_units_per_id'] ?? 1));
            $maxCapRaw = $data['max_discount_amount'] ?? null;
            $data['max_discount_amount'] = ($maxCapRaw !== null && (float) $maxCapRaw > 0) ? round((float) $maxCapRaw, 2) : null;
            $data['cottage_proportional'] = $request->has('cottage_proportional')
                ? $request->boolean('cottage_proportional')
                : $data['requires_id'];
            $data['is_active'] = $request->boolean('is_active', true);

            return $data;
        }

        if ($section === 'verification-types') {
            $data = $request->validate([
                'name'        => 'required|string|min:2|max:100',
                'description' => 'nullable|string|max:255',
                'is_active'   => 'nullable|boolean',
            ]);
            $data['name'] = trim($data['name']);
            $data['description'] = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
            $data['is_active'] = $request->boolean('is_active', true);
            if (! $row) {
                $data['slug'] = DiscountVerificationType::uniqueSlug($data['name']);
                $data['sort_order'] = (int) DiscountVerificationType::query()->max('sort_order') + 1;
            }

            return $data;
        }

        if ($section === 'downpayment') {
            return view('maintenance.index', $this->counts() + [
                'section'         => 'downpayment',
                'rows'            => collect(),
                'downpaymentData' => [
                    'down_payment_required'          => \App\Support\BookingRules::downPaymentEnabled(),
                    'down_payment_percent'           => \App\Support\BookingRules::downPaymentPercent(),
                    'down_payment_allow_custom'      => \App\Support\BookingRules::downPaymentAllowCustom(),
                    'down_payment_percent_room'      => \App\Support\BookingRules::downPaymentPercentOverride('room'),
                    'down_payment_percent_cottage'   => \App\Support\BookingRules::downPaymentPercentOverride('cottage'),
                    'down_payment_percent_exclusive' => \App\Support\BookingRules::downPaymentPercentOverride('exclusive'),
                    'down_payment_policy_title'      => \App\Support\BookingRules::downPaymentPolicyTitle(),
                    'down_payment_policy_notice'     => \App\Support\BookingRules::downPaymentPolicyNotice(),
                    'down_payment_balance_rule'      => \App\Support\BookingRules::downPaymentBalanceRule(),
                    'down_payment_policy_rules'      => implode("\n", \App\Support\BookingRules::downPaymentPolicyRules()),
                ],
            ]);
        }

        if ($section === 'terms') {
            $methods = PaymentMethod::catalog();
            $paymentNames = $methods->pluck('name')->filter()->values()->all();
            $receiptUpload = $methods->contains(fn ($m) => in_array($m->kind, ['ewallet', 'bank', 'online'], true));

            $termsUpdatedAt = SystemSetting::query()
                ->whereIn('key', [
                    'terms_last_updated', 'terms_bookings_rules', 'terms_payments_rules',
                    'terms_cancellation_rules', 'terms_privacy_rules', 'resort_policies',
                    'cancellation_policy_note', 'terms_extra', 'down_payment_percent',
                    'down_payment_required', 'down_payment_policy_title',
                    'down_payment_policy_notice', 'down_payment_balance_rule',
                    'down_payment_policy_rules',
                ])
                ->max('updated_at');

            return view('maintenance.index', $this->counts() + [
                'section'       => 'terms',
                'rows'          => collect(),
                'termsData'     => [
                    'bookings_rules'         => implode("\n", \App\Support\ResortPolicy::bookingsRules()),
                    'payments_rules'         => implode("\n", \App\Support\ResortPolicy::paymentsRules($paymentNames, $receiptUpload)),
                    'down_payment_required'  => \App\Support\BookingRules::downPaymentEnabled(),
                    'down_payment_percent'   => \App\Support\BookingRules::downPaymentPercent(),
                    'down_payment_title'     => \App\Support\BookingRules::downPaymentPolicyTitle(),
                    'down_payment_notice'    => \App\Support\BookingRules::downPaymentPolicyNotice(),
                    'down_payment_balance'   => \App\Support\BookingRules::downPaymentBalanceRule(),
                    'down_payment_rules'     => implode("\n", \App\Support\BookingRules::downPaymentPolicyRules()),
                    'cancellation_rules'     => implode("\n", \App\Support\ResortPolicy::cancellationRules()),
                    'cancellation_note'      => \App\Support\ResortPolicy::cancellationNote(),
                    'house_rules'            => implode("\n", \App\Support\ResortPolicy::houseRules()),
                    'privacy_rules'          => implode("\n", \App\Support\ResortPolicy::privacyRules()),
                    'terms_extra'            => \App\Support\ResortPolicy::extraTerms(),
                    'public_hotline'         => \App\Support\ResortPolicy::hotline(),
                    'contact_email'          => (string) SystemSetting::get('contact_email', ''),
                    'resort_address'         => (string) SystemSetting::get('resort_address', ''),
                    'opens'                  => \App\Support\BookingRules::display(\App\Support\BookingRules::openingTime()),
                    'closes'                 => \App\Support\BookingRules::display(\App\Support\BookingRules::closingTime()),
                    'updated_at'             => $termsUpdatedAt,
                ],
            ]);
        }

        if ($section === 'policies') {
            $data = $request->validate([
                'label'           => 'required|string|min:2|max:120',
                'min_days_before' => 'required|integer|min:0|max:365',
                'max_days_before' => 'nullable|integer|min:0|max:365|gte:min_days_before',
                'refund_percent'  => 'required|integer|min:0|max:100',
                'applies_to'      => 'required|in:room,cottage,both',
                'is_active'       => 'nullable|boolean',
            ]);
            $data['label'] = trim($data['label']);
            $data['max_days_before'] = $request->filled('max_days_before') ? (int) $data['max_days_before'] : null;
            $data['is_active'] = $request->boolean('is_active', true);
            if (! $row) {
                $data['sort_order'] = (int) CancellationPolicyRule::query()->max('sort_order') + 1;
            }

            return $data;
        }

        if ($section === 'roles') {
            $data = $request->validate([
                'name'           => 'required|string|min:2|max:100',
                'position'       => 'required|string|min:2|max:100',
                'department'     => 'required|string|min:2|max:100',
                'description'    => 'nullable|string|max:500',
                'allow_multiple' => 'nullable|boolean',
                'is_active'      => 'nullable|boolean',
                'modules'        => 'required|array|min:1',
            ], [
                'modules.required' => 'Choose at least one module permission for this job role.',
                'modules.min'      => 'Choose at least one module permission for this job role.',
            ]);

            $cleanModules = [];
            $allowedModules = StaffPermission::visibleModules();
            foreach ((array) $request->input('modules', []) as $modKey => $modCfg) {
                if (! isset($allowedModules[$modKey])) {
                    continue;
                }
                $enabled = is_array($modCfg) && ! empty($modCfg['enabled']);
                if (! $enabled) {
                    continue;
                }
                $allowedActions = $allowedModules[$modKey]['actions'];
                $picked = array_values(array_intersect(
                    array_map('strval', (array) ($modCfg['actions'] ?? [])),
                    $allowedActions
                ));
                if ($picked === []) {
                    $picked = ['view'];
                }
                $cleanModules[$modKey] = $picked;
            }

            if ($cleanModules === []) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'modules' => 'Enable at least one module permission for this job role.',
                ]);
            }

            $data['name'] = trim($data['name']);
            $data['position'] = trim($data['position']);
            $data['department'] = trim($data['department']);
            $data['description'] = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
            $data['modules'] = $cleanModules;
            $data['allow_multiple'] = $request->boolean('allow_multiple');
            $data['is_active'] = $request->boolean('is_active', true);

            if (! $row) {
                $data['slug'] = StaffRole::uniqueSlug($data['name']);
                $data['is_system'] = false;
                $data['sort_order'] = (int) StaffRole::query()->max('sort_order') + 1;
            }

            return $data;
        }

        if ($section === 'replies') {
            $data = $request->validate([
                'keyword'   => 'required|string|max:255',
                'category'  => 'required|in:'.implode(',', ChatbotIntent::CATEGORIES),
                'response'  => 'required|string|max:2000',
                'is_active' => 'nullable|boolean',
            ]);
            $data['keyword'] = trim($data['keyword']);
            $data['response'] = trim($data['response']);
            $data['is_active'] = $request->boolean('is_active', true);

            return $data;
        }

        $request->merge([
            'name' => \App\Support\AmenityDictionary::normalizeName((string) $request->input('name')),
        ]);
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($row) {
                    $duplicate = AmenityItem::findDuplicate((string) $value, $row?->id);
                    if ($duplicate) {
                        $fail('This amenity already exists ("'.$duplicate->name.'"). Duplicate entries are not allowed.');

                        return;
                    }
                    $badWord = \App\Support\AmenityDictionary::firstInvalidWord((string) $value);
                    if ($badWord !== null) {
                        $fail('"'.$badWord.'" is not a valid English dictionary word.');
                    }
                },
            ],
            'applies_to' => 'nullable|in:room,cottage,both',
            'icon'       => 'nullable|string|max:40',
            'sort_order' => 'nullable|integer|min:0',
            'is_active'  => 'nullable|boolean',
        ]);
        $data['name'] = \App\Support\AmenityDictionary::normalizeName($data['name']);
        $data['applies_to'] = $request->filled('applies_to')
            ? (string) $request->input('applies_to')
            : ($row?->applies_to ?? 'both');
        $data['is_active'] = $request->boolean('is_active', true);
        $data['icon'] = $request->filled('icon')
            ? $data['icon']
            : ($row?->icon ?? 'bi-check2-square');
        $data['sort_order'] = $request->exists('sort_order')
            ? (int) $request->input('sort_order')
            : (int) ($row?->sort_order ?? ((int) AmenityItem::query()->max('sort_order') + 1));

        return $data;
    }

    private function uploads(Request $request, string $section, $row = null): array
    {
        if ($section === 'payments') {
            if ($request->hasFile('qr_image')) {
                if ($row?->qr_path) {
                    Storage::disk('public')->delete($row->qr_path);
                }

                return ['qr_path' => $request->file('qr_image')->store('payment-qr', 'public')];
            }
            if ($row?->qr_path && $request->boolean('remove_qr')) {
                Storage::disk('public')->delete($row->qr_path);

                return ['qr_path' => null];
            }

            return [];
        }
        if ($section !== 'activities' || ! $request->hasFile('image')) {
            return [];
        }
        if ($row?->image_path) {
            Storage::disk('public')->delete($row->image_path);
        }

        return ['image_path' => $request->file('image')->store('activities', 'public')];
    }

    private function syncGcashAccount(string $section, $row): void
    {
        if ($section !== 'payments') {
            return;
        }

        $code = (string) ($row->code ?? '');
        if ($code === 'gcash') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('gcash_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('gcash_number', (string) $row->account_number);
            }
        } elseif ($code === 'gotyme') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('gotyme_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('gotyme_number', (string) $row->account_number);
            }
        } elseif ($code === 'card') {
            if (filled($row->account_name ?? null)) {
                SystemSetting::set('card_name', (string) $row->account_name);
            }
            if (filled($row->account_number ?? null)) {
                SystemSetting::set('card_number', (string) $row->account_number);
            }
        }
    }

    /**
     * Sync updated position, department, and module permissions to existing staff holding this role.
     */
    private function syncStaffForRole(StaffRole $role, string $previousPosition): int
    {
        $matchPositions = array_values(array_unique(array_filter([
            mb_strtolower(trim($previousPosition)),
            mb_strtolower(trim($role->position)),
        ])));
        if ($matchPositions === []) {
            return 0;
        }

        $staffUsers = User::query()
            ->where('role', 'staff')
            ->whereIn(\Illuminate\Support\Facades\DB::raw('lower(trim(position))'), $matchPositions)
            ->get();

        $modules = is_array($role->modules) ? $role->modules : [];
        foreach ($staffUsers as $staff) {
            $staff->update([
                'position'   => $role->position,
                'department' => $role->department,
            ]);
            $staff->permissions()->delete();
            foreach ($modules as $moduleKey => $actions) {
                $cleanActions = array_values(array_filter(array_map('strval', (array) $actions)));
                if ($cleanActions !== []) {
                    $staff->permissions()->create([
                        'module'  => $moduleKey,
                        'actions' => $cleanActions,
                    ]);
                }
            }
        }

        return $staffUsers->count();
    }
}
