@extends('layouts.app')

@section('title', 'Activities - Talisay Smart Tourism')

@push('styles')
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
@endpush

@section('content')
<div class="res-head">
    <div>
        <h1>{{ __('Activities') }}</h1>
        <p>{{ __('Add what guests can do, then set the schedule, price, meeting point, and what they should bring.') }}</p>
    </div>
    <div class="res-head-actions">
        <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createActivityModal">
            <i class="bi bi-plus-lg"></i>
            <span>{{ __('Add activity') }}</span>
        </button>
    </div>
</div>

@if(session('success'))
    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
@endif
@if(isset($errors) && $errors->any())
    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>
@endif

<div class="unit-stats">
    <div><span>{{ __('Activities') }}</span><strong>{{ $activities->count() }}</strong></div>
    <div><span>{{ __('On the public site') }}</span><strong class="is-good">{{ $showing }}</strong></div>
    <div><span>{{ __('Can be booked') }}</span><strong>{{ $bookable }}</strong></div>
    <div><span>{{ __('Hidden') }}</span><strong class="{{ $activities->count() - $showing > 0 ? 'is-warn' : '' }}">{{ $activities->count() - $showing }}</strong></div>
</div>

<div class="fm-panel mb-6">
    @forelse($activities as $activity)
        @php
            $payload = [
                'id' => $activity->id,
                'title' => $activity->title,
                'description' => $activity->description,
                'schedule' => $activity->schedule,
                'duration' => $activity->duration,
                'price' => $activity->price,
                'max_guests' => $activity->max_guests,
                'daily_limit' => $activity->daily_limit,
                'icon' => $activity->icon ?: 'bi-water',
                'is_active' => (bool) $activity->is_active,
                'is_bookable' => (bool) $activity->is_bookable,
            ];
        @endphp
        <div class="act-row">
            <div class="acct-person">
                @if($activity->imageUrl())
                    <img src="{{ $activity->imageUrl() }}" class="acct-avatar" alt="">
                @else
                    <span class="acct-avatar"><i class="bi {{ $activity->icon ?: 'bi-water' }}"></i></span>
                @endif
                <span>
                    <span class="acct-name">
                        {{ $activity->title }}
                        @unless($activity->is_active)<em class="is-off">{{ __('Hidden') }}</em>@endunless
                    </span>
                    <span class="acct-email">
                        {{ $activity->schedule ?: __('No schedule') }}
                        @if($activity->duration) · {{ $activity->duration }}@endif
                        @if($activity->price !== null) · ₱{{ number_format($activity->price, 0) }} per person @endif
                        @if($activity->max_guests) · Up to {{ $activity->max_guests }} per booking @endif
                        @if($activity->daily_limit) · {{ $activity->daily_limit }} people per day @endif
                        @if($activity->is_bookable) · {{ __('Bookable') }} @endif
                    </span>
                </span>
            </div>
            <div class="fm-actions text-sm">
                @if($activity->is_active)
                    <a href="{{ \App\Support\PortalSites::clientUrl('/activities/'.$activity->id) }}" target="_blank" rel="noopener" class="font-semibold text-sky-700">{{ __('View page') }}</a>
                @endif
                <button type="button"
                        class="font-semibold text-sky-700 bg-transparent border-0 p-0"
                        data-activity='@json($payload)'
                        onclick="openEditActivityModal(this)">{{ __('Edit') }}</button>
                <form action="{{ route('activities.destroy', $activity) }}" method="POST" class="inline" onsubmit="return confirm({{ Js::from(__('Remove this activity?')) }})">
                    @csrf @method('DELETE')
                    <button type="submit" class="font-semibold text-rose-600 bg-transparent border-0 p-0">{{ __('Remove') }}</button>
                </form>
            </div>
        </div>
    @empty
        <div class="fm-row"><span class="text-sm text-slate-400">{{ __('No activities yet. Use Add activity to create the first one.') }}</span></div>
    @endforelse
</div>

{{-- Create activity modal --}}
<div class="modal fade" id="createActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form action="{{ route('activities.store') }}" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                <div class="manual-head">
                    <div>
                        <h5>{{ __('Add activity') }}</h5>
                        <p>{{ __('It appears on the public Activities page as soon as you save it.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && ! old('_method'))
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    @include('activities.fields', ['activity' => null])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Save activity') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit activity modal --}}
<div class="modal fade" id="editActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form id="editActivityForm" action="" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                @method('PUT')
                <div class="manual-head">
                    <div>
                        <h5 id="editActivityTitle">{{ __('Edit activity') }}</h5>
                        <p>{{ __('Update the schedule, price, photo, or booking options.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && old('_method') === 'PUT')
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    @include('activities.fields', ['activity' => null])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Save changes') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openEditActivityModal(btn) {
    let activity = {};
    try {
        activity = JSON.parse(btn.getAttribute('data-activity') || '{}');
    } catch (e) {
        activity = {};
    }

    const form = document.getElementById('editActivityForm');
    const modal = document.getElementById('editActivityModal');
    if (!form || !modal) return;

    form.action = @json(url('/activities-manage')) + '/' + encodeURIComponent(activity.id || '');
    document.getElementById('editActivityTitle').textContent = activity.title
        ? ('Edit ' + activity.title)
        : 'Edit activity';

    const setVal = (name, value) => {
        const el = form.querySelector('[name="' + name + '"]:not([type="hidden"])')
            || form.querySelector('[name="' + name + '"]');
        if (!el) return;
        if (el.type === 'checkbox') {
            el.checked = !!value;
            return;
        }
        el.value = value == null ? '' : value;
    };

    setVal('title', activity.title || '');
    setVal('description', activity.description || '');
    setVal('schedule', activity.schedule || '');
    setVal('duration', activity.duration || '');
    setVal('price', activity.price ?? '');
    setVal('max_guests', activity.max_guests ?? '');
    setVal('daily_limit', activity.daily_limit ?? '');
    setVal('icon', activity.icon || 'bi-water');
    setVal('is_active', activity.is_active !== false);
    setVal('is_bookable', activity.is_bookable !== false);

    const image = form.querySelector('input[name="image"]');
    if (image) image.value = '';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    @if($errors->any() && ! old('_method'))
    const createModal = document.getElementById('createActivityModal');
    if (createModal && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(createModal).show();
    }
    @elseif($errors->any() && old('_method') === 'PUT')
    const editModal = document.getElementById('editActivityModal');
    if (editModal && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(editModal).show();
    }
    @endif
});
</script>
@endpush
