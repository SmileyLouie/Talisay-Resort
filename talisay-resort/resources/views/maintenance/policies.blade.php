@php
    $ps = $policySettings ?? [
        'cancellation_policy_applies_to' => 'room',
        'cancellation_window_days'       => 3,
        'reschedule_enabled'             => true,
        'reschedule_min_days_before'     => 3,
        'reschedule_applies_to'          => 'room',
    ];
    $scopeLabels = [
        'room'    => 'Rooms only (cottages excluded)',
        'cottage' => 'Cottages only',
        'both'    => 'Rooms and cottages',
    ];
@endphp

<div class="res-head" style="margin-bottom: 1rem;">
    <div>
        <h1 class="fm-title mb-1">Cancellation &amp; Reschedule Policy</h1>
        <p class="fm-lead mb-0">Dynamically configure how many days before arrival guests can cancel (with tiered refund percentages) or reschedule their bookings.</p>
    </div>
    <div class="res-head-actions">
        <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createPolicyRuleModal">
            <i class="bi bi-plus-lg"></i>
            <span>Add refund tier</span>
        </button>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger rounded-3 text-xs mb-3">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $hasCottageRefundTier = isset($rows) && $rows->contains(fn ($r) => $r->is_active && in_array($r->applies_to, ['cottage', 'both'], true));
@endphp
@if(!$hasCottageRefundTier)
    <div class="alert alert-warning rounded-3 text-xs mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        <strong>Note:</strong> None of your active refund tiers currently apply to <strong>Cottages</strong>. Edit a tier below and set <em>Applies to = Rooms and cottages</em> if you want paid cottage cancellations to be eligible for tiered refunds.
    </div>
@endif

{{-- 1. Dynamic Cancellation & Reschedule Cutoff Settings --}}
<div class="fm-table-wrap mb-4" style="padding: 18px 20px;">
    <form method="POST" action="{{ route('maintenance.policies.settings') }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-800 mb-0.5"><i class="bi bi-calendar-x text-sky-600 me-1.5"></i>Cancellation Policy Settings</h2>
                    <p class="text-xs text-slate-500 mb-0">Adjust the standard cancellation window and which unit types follow the tiered refund rules below.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Standard cancellation window (days before arrival)</label>
                    <input type="number" name="cancellation_window_days" min="0" max="365" value="{{ old('cancellation_window_days', $ps['cancellation_window_days']) }}" class="form-control-clean text-xs" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Applies to</label>
                    <select name="cancellation_policy_applies_to" class="form-select-clean text-xs" required>
                        @foreach($scopeLabels as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('cancellation_policy_applies_to', $ps['cancellation_policy_applies_to']) === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-800 mb-0.5"><i class="bi bi-calendar2-event text-sky-600 me-1.5"></i>Reschedule Policy Settings</h2>
                    <p class="text-xs text-slate-500 mb-0">Dynamically set how many days before arrival guests are allowed to reschedule their booking.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Minimum days before arrival to reschedule</label>
                    <input type="number" name="reschedule_min_days_before" min="0" max="365" value="{{ old('reschedule_min_days_before', $ps['reschedule_min_days_before']) }}" class="form-control-clean text-xs" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Applies to</label>
                    <select name="reschedule_applies_to" class="form-select-clean text-xs" required>
                        @foreach($scopeLabels as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('reschedule_applies_to', $ps['reschedule_applies_to']) === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0 pt-1">
                    <input type="hidden" name="reschedule_enabled" value="0">
                    <input type="checkbox" name="reschedule_enabled" value="1" @checked(old('reschedule_enabled', $ps['reschedule_enabled']))>
                    Allow guests to reschedule bookings within the allowed window
                </label>
                <div class="pt-1 border-t border-slate-100 space-y-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Maximum Date Changes (Reschedules) per Booking</label>
                        <input type="number" name="max_reschedules_per_booking" min="0" max="10" value="{{ old('max_reschedules_per_booking', \App\Support\ResortPolicy::maxReschedulesPerBooking()) }}" class="form-control-clean text-xs">
                        <span class="block text-[11px] text-slate-500 mt-1">Only successfully committed date changes consume this allowance. Failed previews, declined requests, and unavailable dates do not count.</span>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0">
                        <input type="hidden" name="rescheduled_booking_refundable" value="0">
                        <input type="checkbox" name="rescheduled_booking_refundable" value="1" @checked(old('rescheduled_booking_refundable', \App\Support\ResortPolicy::rescheduledBookingRefundable()))>
                        Allow refunds if a previously rescheduled booking is cancelled
                    </label>
                    <label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0">
                        <input type="hidden" name="noshow_forfeits_payment" value="0">
                        <input type="checkbox" name="noshow_forfeits_payment" value="1" @checked(old('noshow_forfeits_payment', \App\Support\ResortPolicy::noShowForfeitsPayment()))>
                        No-show bookings forfeit paid down payment / reservation payment
                    </label>
                </div>
            </div>
        </div>

        @php
            $modFeeActive = (bool) old('modification_fee_active', (int) \App\Models\SystemSetting::get('modification_fee_active', 0));
            $modFeePct = old('modification_fee_percent', \App\Models\SystemSetting::get('modification_fee_percent', '0'));
            $modFeeTypesRaw = old('modification_fee_applies_to');
            if ($modFeeTypesRaw === null) {
                $storedModTypes = (string) \App\Models\SystemSetting::get('modification_fee_applies_to', 'downgrade,remove_unit,change_unit');
                $modFeeTypesRaw = array_values(array_filter(array_map('trim', explode(',', $storedModTypes))));
            }
            $modFeeTypes = (array) $modFeeTypesRaw;
            $reschFeeActive = (bool) old('reschedule_fee_active', (int) \App\Models\SystemSetting::get('reschedule_fee_active', 0));
            $reschFeePct = old('reschedule_fee_percent', \App\Models\SystemSetting::get('reschedule_fee_percent', '0'));
            $cancelFeeActive = (bool) old('cancellation_fee_active', (int) \App\Models\SystemSetting::get('cancellation_fee_active', 0));
            $cancelFeePct = old('cancellation_fee_percent', \App\Models\SystemSetting::get('cancellation_fee_percent', \App\Support\ResortPolicy::refundAdminFeePercent()));
            $feeEffectiveDate = old('fee_policy_effective_date', \App\Models\SystemSetting::get('fee_policy_effective_date', now()->toDateString()));
            $modTypeChoices = [
                'downgrade' => 'Room / Cottage Downgrade',
                'remove_unit' => 'Remove Room / Cottage',
                'change_unit' => 'Switch Room / Cottage',
                'date_change' => 'Change Dates',
                'add_unit' => 'Add Room / Cottage (usually 0%)',
                'upgrade' => 'Room Upgrade (usually 0%)',
            ];
        @endphp
        <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3" id="policyFeeMaintenanceCard">
            <div>
                <h2 class="text-sm font-bold text-slate-800 mb-0.5"><i class="bi bi-percent text-sky-600 me-1.5"></i>Modification, Rescheduling &amp; Cancellation Fees</h2>
                <p class="text-xs text-slate-500 mb-0">
                    Configure percentage-based fees separately (0% to 100%). Basis: <strong>current net accommodation value before adjustment, excluding prior fees</strong>. Updating these rates does not retroactively alter historical booking snapshots.
                </p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-xs text-slate-800">Modification Fee (%)</strong>
                        <label class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 mb-0 cursor-pointer">
                            <input type="hidden" name="modification_fee_active" value="0">
                            <input type="checkbox" name="modification_fee_active" value="1" @checked($modFeeActive)>
                            Active
                        </label>
                    </div>
                    <input type="number" id="policyModFeePct" name="modification_fee_percent" step="0.01" min="0" max="100"
                           value="{{ $modFeePct }}" data-percent-fee="1" data-no-validate="1"
                           class="form-control-clean text-xs w-full bg-white" placeholder="0">
                    <span class="block text-[11px] text-slate-500">Enter 0 for free modifications.</span>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-xs text-slate-800">Rescheduling Fee (%)</strong>
                        <label class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 mb-0 cursor-pointer">
                            <input type="hidden" name="reschedule_fee_active" value="0">
                            <input type="checkbox" name="reschedule_fee_active" value="1" @checked($reschFeeActive)>
                            Active
                        </label>
                    </div>
                    <input type="number" id="policyReschFeePct" name="reschedule_fee_percent" step="0.01" min="0" max="100"
                           value="{{ $reschFeePct }}" data-percent-fee="1" data-no-validate="1"
                           class="form-control-clean text-xs w-full bg-white" placeholder="0">
                    <span class="block text-[11px] text-slate-500">Applied on committed date changes when active.</span>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-xs text-slate-800">Cancellation Fee (%)</strong>
                        <label class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 mb-0 cursor-pointer">
                            <input type="hidden" name="cancellation_fee_active" value="0">
                            <input type="checkbox" name="cancellation_fee_active" value="1" @checked($cancelFeeActive)>
                            Active
                        </label>
                    </div>
                    <input type="number" id="policyCancelFeePct" name="cancellation_fee_percent" step="0.01" min="0" max="100"
                           value="{{ $cancelFeePct }}" data-percent-fee="1" data-no-validate="1"
                           class="form-control-clean text-xs w-full bg-white" placeholder="0">
                    <span class="block text-[11px] text-slate-500">Used alongside approved cancellation settlement tiers.</span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-1">
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Applicable Modification Types</label>
                    <div class="flex flex-wrap gap-3">
                        @foreach($modTypeChoices as $mtKey => $mtLabel)
                            <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 mb-0 cursor-pointer">
                                <input type="checkbox" name="modification_fee_applies_to[]" value="{{ $mtKey }}" @checked(in_array($mtKey, $modFeeTypes, true))>
                                {{ $mtLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label for="policyFeeEffectiveDate" class="block text-xs font-semibold text-slate-700 mb-1">Policy Effective Date</label>
                    <input type="date" id="policyFeeEffectiveDate" name="fee_policy_effective_date" value="{{ $feeEffectiveDate }}" class="form-control-clean text-xs w-full">
                    <span class="block text-[11px] text-slate-500 mt-1">Applies prospectively from this date.</span>
                </div>
            </div>
        </div>

        @php
            $refundCatalog = \App\Support\ResortPolicy::refundMethodCatalog();
            $refundEnabled = old('refund_methods_enabled', \App\Support\ResortPolicy::refundMethodsEnabled());
            $refundSla = old('refund_processing_days', \App\Support\ResortPolicy::refundProcessingDays());
            $refundFee = old('refund_admin_fee_percent', \App\Support\ResortPolicy::refundAdminFeePercent());
            $refundForceMajeure = old('refund_allow_force_majeure', \App\Support\ResortPolicy::refundAllowForceMajeure());
        @endphp
        <div class="rounded-xl border border-sky-200 bg-sky-50/40 p-4 space-y-3">
            <div>
                <h2 class="text-sm font-bold text-slate-800 mb-0.5"><i class="bi bi-arrow-counterclockwise text-sky-600 me-1.5"></i>Refund Policy &amp; Payout Settings</h2>
                <p class="text-xs text-slate-500 mb-0">Controls refund processing timeframe, available payout channels, optional admin fee, and force majeure overrides. Syncs automatically to Terms &amp; Conditions and Guest Cancel Preview.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Refund processing timeframe (SLA)</label>
                    <input type="text" name="refund_processing_days" maxlength="80" value="{{ $refundSla }}" placeholder="e.g., 3–5 business days" class="form-control-clean text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Voluntary cancellation processing fee (%)</label>
                    <input type="number" name="refund_admin_fee_percent" step="0.5" min="0" max="50" value="{{ $refundFee }}" data-percent-fee="1" data-percent-max="50" data-no-validate="1" class="form-control-clean text-xs">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Allowed Refund Channels</label>
                <div class="flex flex-wrap gap-3">
                    @foreach($refundCatalog as $mCode => $mLabel)
                        <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 mb-0">
                            <input type="checkbox" name="refund_methods_enabled[]" value="{{ $mCode }}" @checked(in_array($mCode, (array) $refundEnabled, true))>
                            {{ $mLabel }}
                        </label>
                    @endforeach
                </div>
            </div>
            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 mb-0 pt-1">
                <input type="hidden" name="refund_allow_force_majeure" value="0">
                <input type="checkbox" name="refund_allow_force_majeure" value="1" @checked($refundForceMajeure)>
                Allow Admin/Staff to grant 100% Force Majeure / Weather Override refunds even within 24 hours of check-in
            </label>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn-ocean">Save policy settings</button>
        </div>
    </form>
</div>

{{-- 2. Dynamic Cancellation Refund Tiers Table --}}
<div class="fm-table-wrap mb-4">
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>Rule / Tier</th>
                    <th>Days Before Arrival</th>
                    <th>Refund % of Total Paid</th>
                    <th>Applies To</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $rule)
                    <tr>
                        <td class="font-semibold text-slate-800">{{ $rule->label }}</td>
                        <td class="text-xs text-slate-600">{{ $rule->daysSummary() }}</td>
                        <td class="text-xs font-bold {{ $rule->refund_percent >= 100 ? 'text-emerald-600' : ($rule->refund_percent > 0 ? 'text-amber-600' : 'text-rose-600') }}">
                            {{ $rule->refund_percent }}%
                        </td>
                        <td class="text-xs text-slate-600">{{ $scopeLabels[$rule->applies_to] ?? ucfirst($rule->applies_to) }}</td>
                        <td>
                            <span class="text-xs font-semibold {{ $rule->is_active ? 'text-emerald-600' : 'text-slate-400' }}">
                                {{ $rule->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end whitespace-nowrap">
                            <button type="button" class="btn-secondary-clean btn-sm" style="padding:5px 12px;font-size:12px;"
                                data-bs-toggle="modal" data-bs-target="#editPolicyRuleModal{{ $rule->id }}">Edit</button>
                            <form method="POST" action="{{ route('maintenance.destroy', ['policies', $rule->id]) }}" class="d-inline ms-2"
                                onsubmit="return confirm('Remove this refund tier?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-link-danger text-xs">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-xs text-slate-400 py-4">No cancellation refund tiers configured yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Add Refund Tier Modal --}}
<div class="modal fade" id="createPolicyRuleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
        <div class="modal-content unit-modal-content">
            <form method="POST" action="{{ route('maintenance.store', 'policies') }}" class="unit-modal-form">
                @csrf
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Add cancellation refund tier</h5>
                        <p class="fm-lead mb-0 text-xs">Define days before arrival and refund percentage of total amount paid.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="fm-row">
                        <label>Rule label <span class="req-star">*</span></label>
                        <input type="text" name="label" class="form-control-clean text-xs" required maxlength="120" placeholder="Rule label">
                    </div>
                    <div class="fm-row">
                        <label>Min days before arrival <span class="req-star">*</span></label>
                        <input type="number" name="min_days_before" min="0" max="365" value="2" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>Max days before arrival<span class="hint">Leave blank for "X+ days" (no upper limit).</span></label>
                        <input type="number" name="max_days_before" min="0" max="365" class="form-control-clean text-xs" placeholder="Optional (unlimited)">
                    </div>
                    <div class="fm-row">
                        <label>Refund percentage (%) <span class="req-star">*</span></label>
                        <input type="number" name="refund_percent" min="0" max="100" value="50" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>Applies to <span class="req-star">*</span></label>
                        <select name="applies_to" class="form-select-clean text-xs" required>
                            @foreach($scopeLabels as $val => $lbl)
                                <option value="{{ $val }}" @selected($val === 'room')>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>Status</label>
                        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" checked>
                            Active
                        </label>
                    </div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-ocean">Save tier</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Refund Tier Modals --}}
@foreach($rows as $rule)
<div class="modal fade" id="editPolicyRuleModal{{ $rule->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
        <div class="modal-content unit-modal-content">
            <form method="POST" action="{{ route('maintenance.update', ['policies', $rule->id]) }}" class="unit-modal-form">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Edit refund tier</h5>
                        <p class="fm-lead mb-0 text-xs">Update days before arrival or refund percentage.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="fm-row">
                        <label>Rule label <span class="req-star">*</span></label>
                        <input type="text" name="label" value="{{ $rule->label }}" class="form-control-clean text-xs" required maxlength="120">
                    </div>
                    <div class="fm-row">
                        <label>Min days before arrival <span class="req-star">*</span></label>
                        <input type="number" name="min_days_before" min="0" max="365" value="{{ $rule->min_days_before }}" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>Max days before arrival<span class="hint">Leave blank for "X+ days" (no upper limit).</span></label>
                        <input type="number" name="max_days_before" min="0" max="365" value="{{ $rule->max_days_before }}" class="form-control-clean text-xs" placeholder="Optional (unlimited)">
                    </div>
                    <div class="fm-row">
                        <label>Refund percentage (%) <span class="req-star">*</span></label>
                        <input type="number" name="refund_percent" min="0" max="100" value="{{ $rule->refund_percent }}" class="form-control-clean text-xs" required>
                    </div>
                    <div class="fm-row">
                        <label>Applies to <span class="req-star">*</span></label>
                        <select name="applies_to" class="form-select-clean text-xs" required>
                            @foreach($scopeLabels as $val => $lbl)
                                <option value="{{ $val }}" @selected($rule->applies_to === $val)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="fm-row">
                        <label>Status</label>
                        <label class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-0">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked($rule->is_active)>
                            Active
                        </label>
                    </div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-ocean">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.AdminRev || typeof window.AdminRev.bindPercentValidation !== 'function') return;
    document.querySelectorAll('[data-percent-fee="1"]').forEach(function (inp) {
        const maxVal = inp.dataset.percentMax ? Number(inp.dataset.percentMax) : 100;
        window.AdminRev.bindPercentValidation(inp, 0, Number.isFinite(maxVal) ? maxVal : 100);
    });
});
</script>
