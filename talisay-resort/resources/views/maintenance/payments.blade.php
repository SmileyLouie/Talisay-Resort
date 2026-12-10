@php
    \App\Models\PaymentMethod::ensureGuestMethods();
    $order = array_flip(['card', 'gcash', 'gotyme']);
    $methods = \App\Models\PaymentMethod::query()
        ->whereIn('code', \App\Models\PaymentMethod::GUEST_CODES)
        ->get()
        ->sortBy(fn ($row) => $order[$row->code] ?? 99)
        ->values();
@endphp

<style>
    .modal-dialog.unit-modal-dialog { max-width: 760px; max-height: calc(100vh - 2.5rem); margin: 1.25rem auto; }
    .unit-modal-content {
        max-height: calc(100vh - 2rem);
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    .unit-modal-form {
        display: flex;
        flex-direction: column;
        min-height: 0;
        flex: 1 1 auto;
        overflow: hidden;
    }
    .unit-modal-form .modal-body { overflow-y: auto; min-height: 0; }
</style>

<div class="res-head" style="margin-bottom: 1rem;">
    <div>
        <h1 class="fm-title mb-1">{{ __('Payments') }}</h1>
        <p class="fm-lead mb-0">{{ __('Guests pay online with Card, GCash, or GoTyme. Edit each method in the table below.') }}</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('utilities.index', ['tab' => 'downpayment']) }}" class="btn-secondary-clean">
            <i class="bi bi-shield-check"></i>
            <span>{{ __('Edit Downpayment Policy') }}</span>
        </a>
    </div>
</div>

<div class="mb-4 rounded-2xl border border-sky-200 bg-sky-50/70 px-4 py-3 flex flex-wrap items-start justify-between gap-3 text-xs">
    <div class="space-y-1">
        <div class="font-bold text-slate-900">
            <i class="bi bi-shield-check text-sky-600 me-1"></i>
            {{ \App\Support\BookingRules::downPaymentPolicyTitle() }}
            <span class="ms-1 px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[11px] font-bold">
                {{ \App\Support\BookingRules::downPaymentEnabled() ? \App\Support\BookingRules::downPaymentPercent().'% Active' : 'Disabled' }}
            </span>
        </div>
        <div class="text-slate-700">{{ \App\Support\BookingRules::downPaymentPolicyNotice() }}</div>
    </div>
    <a href="{{ route('utilities.index', ['tab' => 'downpayment']) }}" class="font-bold text-sky-700 hover:text-sky-900 no-underline whitespace-nowrap">
        <i class="bi bi-gear me-1"></i>{{ __('Edit in Utilities') }}
    </a>
</div>

@if(session('success'))
    <div class="fm-alert-success">{{ session('success') }}</div>
@endif
@if(isset($errors) && $errors->any())
    <div class="fm-alert-error">{{ $errors->first() }}</div>
@endif

<div class="fm-table-wrap mb-6">
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th>{{ __('Method') }}</th>
                    <th>{{ __('Where offered') }}</th>
                    <th>{{ __('Details') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($methods as $row)
                @php
                    $account = \App\Models\PaymentMethod::details($row);
                    $where = match ($row->code) {
                        'card', 'gcash', 'gotyme' => __('Guest booking + Manual'),
                        default => __('Booking forms'),
                    };
                    $details = match ($row->code) {
                        'gcash', 'gotyme' => trim(($account['name'] ?: '—').' · '.($account['number'] ?: '—').' · Auto QR ready'),
                        'card' => trim(($account['name'] ?: '—').' · '.($account['number'] ?: '—').' · Auto-pay to admin card'),
                        default => ucfirst((string) $row->kind),
                    };
                @endphp
                <tr>
                    <td>
                        <strong>
                            @if($row->code === 'gcash')
                                <i class="bi bi-phone-fill" aria-hidden="true"></i>
                            @elseif($row->code === 'gotyme')
                                <i class="bi bi-bank" aria-hidden="true"></i>
                            @elseif($row->code === 'card')
                                <i class="bi bi-credit-card-fill" aria-hidden="true"></i>
                            @else
                                <i class="bi bi-cash-stack" aria-hidden="true"></i>
                            @endif
                            {{ $row->name }}
                        </strong>
                    </td>
                    <td>{{ $where }}</td>
                    <td>{{ $details }}</td>
                    <td>
                        <span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">
                            {{ $row->is_active ? __('Active') : __('Hidden') }}
                        </span>
                    </td>
                    <td class="text-end">
                        <button type="button" class="btn-secondary-clean text-xs" style="width:auto;" data-bs-toggle="modal" data-bs-target="#editPaymentModal-{{ $row->id }}">
                            {{ __('Edit') }}
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-slate-400">{{ __('No payment methods found.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@foreach($methods as $row)
    <div class="modal fade" id="editPaymentModal-{{ $row->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
            <div class="modal-content manual-modal unit-modal-content">
                <form method="POST"
                      action="{{ route('maintenance.update', ['payments', $row->id]) }}"
                      enctype="multipart/form-data"
                      class="unit-modal-form">
                    @csrf
                    @method('PUT')
                    <div class="manual-head">
                        <div>
                            <h5>
                                @if($row->code === 'gcash')
                                    {{ __('Edit GCash') }}
                                @elseif($row->code === 'gotyme')
                                    {{ __('Edit GoTyme') }}
                                @elseif($row->code === 'card')
                                    {{ __('Edit Card') }}
                                @else
                                    {{ __('Edit Cash on arrival') }}
                                @endif
                            </h5>
                            <p>
                                @if($row->code === 'gcash')
                                    {{ __('Account name, number, and guest instructions for Online payment → GCash.') }}
                                @elseif($row->code === 'gotyme')
                                    {{ __('Account name, number, and guest instructions for Online payment → GoTyme.') }}
                                @elseif($row->code === 'card')
                                    {{ __('Admin cardholder name, card number, and guest instructions for Online payment → Card.') }}
                                @else
                                    {{ __('What front-desk staff and walk-in guests read for Cash on arrival (Manual booking only).') }}
                                @endif
                            </p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body unit-modal-body">
                        @if($errors->any() && (int) old('editing_payment_id') === (int) $row->id)
                            <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                        @endif
                        <input type="hidden" name="editing_payment_id" value="{{ $row->id }}">
                        @include('maintenance.fields', ['row' => $row, 'section' => 'payments'])
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn-ocean">{{ __('Save changes') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endforeach

@if($errors->any() && old('editing_payment_id'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    const id = @json((string) old('editing_payment_id'));
    const modal = document.getElementById('editPaymentModal-' + id);
    if (modal && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
});
</script>
@endif
