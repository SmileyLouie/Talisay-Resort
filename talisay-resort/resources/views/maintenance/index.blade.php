@extends('layouts.app')

@section('title', 'File Maintenance - Talisay Smart Tourism')

@section('content')
@php
    $section = $section ?? 'variants';
    $rows = $rows ?? collect();
    $lists = [
        'variants'   => ['Variants', 'bi-stars'],
        'payments'   => ['Payments', 'bi-wallet2'],
        'vat'        => ['VAT / Tax', 'bi-percent'],
        'amenities'  => ['Amenities', 'bi-check2-square'],
        'replies'    => ['Chat replies', 'bi-chat-left-text'],
        'exclusive'  => ['Exclusive booking', 'bi-gem'],
    ];
    $copy = [
        'variants'   => 'Add a style for rooms only, cottages only, or both, and set the default rate used on a new unit (rooms per night, cottages per day).',
        'payments'   => 'Guests pay online with Card or GCash.',
        'exclusive'  => 'Edit the exclusive booking guests see: the title, description, information, nightly rate, and occasion choices.',
        'amenities'  => 'Wi-Fi, air-conditioning, and other features offered on a unit.',
        'replies'    => 'Questions the AI chatbot should answer. Separate words with commas. Guests hear the reply when their message matches.',
    ];
    $noun = [
        'variants'   => 'variant',
        'payments'   => 'payment method',
        'amenities'  => 'amenity',
        'replies'    => 'chat reply',
    ];
    $openCreate = $errors->any() && ! old('editing_id') && in_array($section, ['variants', 'amenities'], true);
@endphp

<style>
    .modal-dialog.unit-modal-dialog { max-width: 640px; max-height: calc(100vh - 2.5rem); margin: 1.25rem auto; }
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

<div class="fm-page">
    <div class="fm-main">
        @if(!empty($onlyTab))
            @include('maintenance.records')
        @elseif($section === 'payments')
            @include('maintenance.payments')
        @elseif($section === 'vat')
            @include('maintenance.vat')
        @elseif($section === 'exclusive')
            @php
                $occasionLines = collect(preg_split('/\r\n|\r|\n/', (string) ($exclusiveOccasions ?? '')))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->values();
                $exclusiveRows = [
                    ['key' => 'Title', 'value' => $exclusiveTitle ?? ''],
                    ['key' => 'Description', 'value' => $exclusiveDescription ?? ''],
                    ['key' => 'Information', 'value' => $exclusiveInformation ?? ''],
                    ['key' => 'Nightly price', 'value' => filled($exclusiveRate ?? null)
                        ? '₱'.number_format((float) $exclusiveRate, 2).' / night'
                        : 'Auto · ₱'.number_format((float) ($exclusiveComputed ?? 0), 2).' / night'],
                    ['key' => 'Occasions', 'value' => $occasionLines->isEmpty() ? 'None set' : $occasionLines->count().' choices'],
                ];
            @endphp
            <div class="res-head" style="margin-bottom: 1rem;">
                <div>
                    <h1 class="fm-title mb-1">Exclusive booking</h1>
                    <p class="fm-lead mb-0">{{ $copy['exclusive'] }}</p>
                </div>
                <div class="res-head-actions">
                    <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#editExclusiveModal">
                        <i class="bi bi-pencil"></i>
                        <span>Edit exclusive booking</span>
                    </button>
                </div>
            </div>

            <div class="fm-table-wrap mb-4">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                <th>Setting</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($exclusiveRows as $item)
                            <tr>
                                <td><strong>{{ $item['key'] }}</strong></td>
                                <td style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit($item['value'], 160) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <h2 class="fm-title">Occasion choices</h2>
            <p class="fm-lead">These appear on the exclusive booking form.</p>
            <div class="fm-table-wrap">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                <th style="width:4rem;">#</th>
                                <th>Occasion</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($occasionLines as $i => $line)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $line }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="2" class="text-slate-400">No occasions saved yet. Use Edit exclusive booking to add them.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal fade" id="editExclusiveModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('settings.save') }}" class="unit-modal-form">
                            @csrf
                            @method('PUT')
                            <div class="manual-head">
                                <div>
                                    <h5>Edit exclusive booking</h5>
                                    <p>Update what guests see on the exclusive booking page and form.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                <div class="fm-row">
                                    <label>Title<span class="hint">Shown as the heading on the exclusive booking page and in the booking form.</span></label>
                                    <input type="text" name="settings[exclusive_title]" value="{{ old('settings.exclusive_title', $exclusiveTitle) }}" class="form-control-clean text-xs" maxlength="120" required>
                                </div>
                                <div class="fm-row">
                                    <label>Description<span class="hint">The paragraph under the heading. This is what guests read first.</span></label>
                                    <textarea name="settings[exclusive_description]" rows="5" class="form-control-clean text-xs" required>{{ old('settings.exclusive_description', $exclusiveDescription) }}</textarea>
                                </div>
                                <div class="fm-row">
                                    <label>Information<span class="hint">The details in “What this booking is.” Rate, dates, and the visitor cap stay live.</span></label>
                                    <textarea name="settings[exclusive_information]" rows="4" class="form-control-clean text-xs" required>{{ old('settings.exclusive_information', $exclusiveInformation) }}</textarea>
                                </div>
                                <div class="fm-row">
                                    <label>Nightly price<span class="hint">Leave blank to use the sum of room and cottage nightly rates (₱{{ number_format($exclusiveComputed ?? 0, 2) }} right now).</span></label>
                                    <div class="flex items-center gap-2">
                                        <input type="number" step="0.01" min="0" name="settings[exclusive_nightly_rate]" value="{{ old('settings.exclusive_nightly_rate', $exclusiveRate) }}" class="form-control-clean text-xs" style="max-width: 180px;" placeholder="Nightly rate">
                                        <span class="text-xs text-slate-400">PHP / night</span>
                                    </div>
                                </div>
                                <div class="fm-row">
                                    <label>What is this booking for?<span class="hint">One occasion per line. These choices appear on the exclusive booking form.</span></label>
                                    <textarea name="settings[exclusive_occasions]" rows="8" class="form-control-clean text-xs">{{ old('settings.exclusive_occasions', $exclusiveOccasions) }}</textarea>
                                </div>
                            </div>
                            <div class="manual-foot">
                                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn-ocean">Save exclusive booking</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <div class="res-head" style="margin-bottom: 1rem;">
                <div>
                    <h1 class="fm-title mb-1">{{ $lists[$section][0] }}</h1>
                    <p class="fm-lead mb-0">{{ $copy[$section] }}</p>
                </div>
                @if(in_array($section, ['variants', 'amenities'], true))
                <div class="res-head-actions">
                    <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createFmModal">
                        <i class="bi bi-plus-lg"></i>
                        <span>Add {{ $noun[$section] }}</span>
                    </button>
                </div>
                @endif
            </div>

            @if(isset($errors) && $errors->any() && ! old('editing_id'))
                <div class="fm-alert-error">{{ $errors->first() }}</div>
            @endif

            <div class="fm-table-wrap">
                <div class="table-responsive">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                @if($section === 'variants')
                                    <th>Variant</th>
                                    <th>Applies to</th>
                                    <th>Nightly price</th>
                                    <th>Status</th>
                                    <th></th>
                                @elseif($section === 'amenities')
                                    <th>Amenity</th>
                                    <th>Status</th>
                                    <th></th>
                                @else
                                    <th>Name</th>
                                    <th>Status</th>
                                    <th></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                            <tr>
                                @if($section === 'variants')
                                    <td><strong>{{ $row->label }}</strong></td>
                                    <td>{{ $row->applies_to === 'room' ? 'Rooms only' : ($row->applies_to === 'cottage' ? 'Cottages only' : 'Rooms and cottages') }}</td>
                                    <td>{{ $row->price_per_night !== null ? '₱'.number_format($row->price_per_night, 0) : '—' }}</td>
                                    <td><span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? 'Active' : 'Hidden' }}</span></td>
                                @elseif($section === 'amenities')
                                    <td><strong>{{ $row->name }}</strong></td>
                                    <td><span class="{{ $row->is_active ? 'fm-status-on' : 'fm-status-off' }}">{{ $row->is_active ? 'Active' : 'Hidden' }}</span></td>
                                @else
                                    <td><strong>{{ $row->name ?? $row->keyword ?? $row->title ?? 'Item' }}</strong></td>
                                    <td><span class="{{ ($row->is_active ?? true) ? 'fm-status-on' : 'fm-status-off' }}">{{ ($row->is_active ?? true) ? 'Active' : 'Hidden' }}</span></td>
                                @endif
                                <td>
                                    <div class="fm-table-actions">
                                        <button type="button" class="btn-secondary-clean text-xs" style="width:auto;" data-bs-toggle="modal" data-bs-target="#editFmModal-{{ $row->id }}">Edit</button>
                                        @unless($row->is_system ?? false)
                                        <form action="{{ route('maintenance.destroy', [$section, $row->id]) }}" method="POST" onsubmit="return confirm('Remove this record?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="font-semibold text-rose-600 bg-transparent border-0 p-0 text-xs">Remove</button>
                                        </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="text-slate-400">Nothing saved here yet. Use Add {{ $noun[$section] ?? 'item' }} to create one.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if(in_array($section, ['variants', 'amenities'], true))
            <div class="modal fade" id="createFmModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('maintenance.store', $section) }}" enctype="multipart/form-data" class="unit-modal-form">
                            @csrf
                            <div class="manual-head">
                                <div>
                                    <h5>Add {{ $noun[$section] }}</h5>
                                    <p>It shows up on the matching page as soon as you save it.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                @if($errors->any() && ! old('editing_id'))
                                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                                @endif
                                @include('maintenance.fields', ['row' => null, 'section' => $section])
                            </div>
                            <div class="manual-foot">
                                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn-ocean">Save</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @foreach($rows as $row)
            <div class="modal fade" id="editFmModal-{{ $row->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered unit-modal-dialog">
                    <div class="modal-content manual-modal unit-modal-content">
                        <form method="POST" action="{{ route('maintenance.update', [$section, $row->id]) }}" enctype="multipart/form-data" class="unit-modal-form">
                            @csrf @method('PUT')
                            <input type="hidden" name="editing_id" value="{{ $row->id }}">
                            <div class="manual-head">
                                <div>
                                    <h5>Edit {{ $noun[$section] }}</h5>
                                    <p>Update this {{ $noun[$section] }} and save your changes.</p>
                                </div>
                                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div class="modal-body unit-modal-body">
                                @if($errors->any() && (int) old('editing_id') === (int) $row->id)
                                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                                @endif
                                @include('maintenance.fields', ['row' => $row, 'section' => $section])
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

            @if($openCreate || ($errors->any() && old('editing_id')))
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                @if($openCreate)
                const createModal = document.getElementById('createFmModal');
                if (createModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(createModal).show();
                @endif
                @if($errors->any() && old('editing_id'))
                const editModal = document.getElementById('editFmModal-' + @json((string) old('editing_id')));
                if (editModal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(editModal).show();
                @endif
            });
            </script>
            @endif
            @endif
        @endif
    </div>
</div>
@endsection
