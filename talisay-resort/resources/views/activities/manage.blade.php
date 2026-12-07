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
        <p>{{ __('Manage resort activities with consistent add, edit, and delete controls, pricing, and daily guest limits.') }}</p>
    </div>
    <div class="res-head-actions">
        <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createActivityModal">
            <i class="bi bi-plus-lg"></i>
            <span>{{ __('Add activity') }}</span>
        </button>
    </div>
</div>

@if(session('success'))
    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ session('error') }}</div>
@endif
@if(isset($errors) && $errors->any())
    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ $errors->first() }}</div>
@endif

<div class="unit-stats unit-stats-variants">
    <div><span>{{ __('Activities') }}</span><strong>{{ $activities->count() }}</strong></div>
    <div><span>{{ __('Available') }}</span><strong class="is-good">{{ $showing }}</strong></div>
    <div><span>{{ __('Unavailable') }}</span><strong class="{{ $activities->count() - $showing > 0 ? 'is-bad' : '' }}">{{ $activities->count() - $showing }}</strong></div>
</div>

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden mb-6">
    <div class="res-toolbar">
        <div class="res-search unit-search">
            <i class="bi bi-search"></i>
            <input type="search" id="activitySearch" class="form-control-clean" placeholder="{{ __('Find an activity...') }}" aria-label="{{ __('Find an activity') }}">
        </div>
        <select id="activityStatusFilter" class="form-select-clean res-select" aria-label="{{ __('Filter by status') }}">
            <option value="all">{{ __('Status: all') }}</option>
            <option value="active">{{ __('Available') }}</option>
            <option value="inactive">{{ __('Unavailable') }}</option>
        </select>
        <span class="unit-count" id="activityCount">{{ $activities->count() }} {{ $activities->count() === 1 ? __('activity') : __('activities') }}</span>
    </div>

    <div class="table-responsive">
        <table class="table-clean unit-table">
            <thead>
                <tr>
                    <th>{{ __('Activity') }}</th>
                    <th>{{ __('Price / person') }}</th>
                    <th>{{ __('Daily limit') }}</th>
                    <th>{{ __('Max guests') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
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
                            'image_url' => $activity->imageUrl(),
                            'is_active' => (bool) $activity->is_active,
                            'is_bookable' => (bool) $activity->is_bookable,
                        ];
                    @endphp
                    <tr class="activity-row"
                        data-search="{{ strtolower($activity->title.' '.$activity->description) }}"
                        data-status="{{ $activity->is_active ? 'active' : 'inactive' }}">
                        <td>
                            <div class="unit-cell">
                                <div class="unit-thumb">
                                    @if($activity->imageUrl())
                                        <img src="{{ $activity->imageUrl() }}" alt="" loading="lazy">
                                    @else
                                        <i class="bi {{ $activity->icon ?: 'bi-water' }}"></i>
                                    @endif
                                </div>
                                <div>
                                    <div class="unit-name">{{ $activity->title }}</div>
                                    <div class="res-note">{{ \Illuminate\Support\Str::limit($activity->description ?: __('Resort activity'), 65) }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="res-money">
                            <strong>{{ $activity->price !== null ? '₱'.number_format((float) $activity->price, 2) : __('Free') }}</strong>
                        </td>
                        <td>{{ $activity->daily_limit ? $activity->daily_limit.' / day' : '—' }}</td>
                        <td>{{ $activity->max_guests ? 'Up to '.$activity->max_guests : 'No limit' }}</td>
                        <td>
                            <span class="{{ $activity->is_active ? 'fm-status-on' : 'fm-status-off' }}">
                                {{ $activity->is_active ? __('Available') : __('Unavailable') }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="unit-actions">
                                <button type="button"
                                        class="res-icon-btn"
                                        title="{{ __('Edit') }} {{ $activity->title }}"
                                        aria-label="{{ __('Edit') }} {{ $activity->title }}"
                                        data-activity='@json($payload)'
                                        onclick="openEditActivityModal(this)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button type="button"
                                        class="res-icon-btn unit-delete"
                                        title="{{ __('Delete') }} {{ $activity->title }}"
                                        aria-label="{{ __('Delete') }} {{ $activity->title }}"
                                        data-id="{{ $activity->id }}"
                                        data-title="{{ $activity->title }}"
                                        onclick="openDeleteActivityModal(this)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-12 text-slate-400">
                            <p class="text-sm mb-0">{{ __('No activities yet. Use Add activity to create the first one.') }}</p>
                        </td>
                    </tr>
                @endforelse
                @if($activities->isNotEmpty())
                    <tr id="activityNoMatch" hidden>
                        <td colspan="6" class="text-center py-10 text-slate-400">
                            <p class="text-sm mb-0">{{ __('No activities match your search or filter.') }}</p>
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

{{-- Add Activity Modal --}}
<div class="modal fade" id="createActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form action="{{ route('activities.store') }}" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                <div class="manual-head">
                    <div>
                        <h5>{{ __('Add activity') }}</h5>
                        <p>{{ __('Fill in the activity details, pricing, and guest limits.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && ! old('_method'))
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    @include('activities.fields', ['activity' => null, 'mode' => 'create'])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Add activity') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Activity Modal --}}
<div class="modal fade" id="editActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
        <div class="modal-content manual-modal unit-modal-content">
            <form id="editActivityForm" action="{{ old('editing_id') ? url('/activities-manage/'.old('editing_id')) : '' }}" method="POST" enctype="multipart/form-data" class="unit-modal-form">
                @csrf
                @method('PUT')
                <input type="hidden" name="editing_id" id="editActivityId" value="{{ old('editing_id') }}">
                <div class="manual-head">
                    <div>
                        <h5 id="editActivityTitle">{{ __('Edit activity') }}</h5>
                        <p>{{ __('Update the title, description, price, photo, or availability.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body unit-modal-body">
                    @if($errors->any() && old('_method') === 'PUT')
                    <div class="unit-modal-error" role="alert">{{ $errors->first() }}</div>
                    @endif
                    <div id="editActivityPhotoPreview" class="mb-3 hidden items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-600">
                        <img id="editActivityPhotoImg" src="" alt="" class="w-12 h-12 rounded-lg object-cover border border-slate-200">
                        <span>{{ __('Current photo saved. Upload a new photo below only if you want to replace it.') }}</span>
                    </div>
                    @include('activities.fields', ['activity' => null, 'mode' => 'edit'])
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean">{{ __('Save changes') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Delete Activity Confirmation Modal --}}
<div class="modal fade" id="deleteActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content manual-modal">
            <form id="deleteActivityForm" action="" method="POST">
                @csrf
                @method('DELETE')
                <div class="manual-head">
                    <div>
                        <h5 id="deleteActivityTitle">{{ __('Delete activity') }}</h5>
                        <p>{{ __('Confirm removal of this activity from the resort catalog.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body text-sm text-slate-600">
                    <p class="mb-0" id="deleteActivityMessage">{{ __('Are you sure you want to delete this activity? This action cannot be undone.') }}</p>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean" style="background:#dc2626;border-color:#dc2626;">{{ __('Delete activity') }}</button>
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

    form.action = '/activities-manage/' + encodeURIComponent(activity.id || '');
    const idInput = document.getElementById('editActivityId');
    if (idInput) idInput.value = activity.id || '';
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
    setVal('is_active', activity.is_active !== false);

    const preview = document.getElementById('editActivityPhotoPreview');
    const previewImg = document.getElementById('editActivityPhotoImg');
    if (preview && previewImg) {
        if (activity.image_url) {
            previewImg.src = activity.image_url;
            preview.classList.remove('hidden');
            preview.classList.add('flex');
        } else {
            previewImg.src = '';
            preview.classList.add('hidden');
            preview.classList.remove('flex');
        }
    }

    const image = form.querySelector('input[name="image"]');
    if (image) image.value = '';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
}

function openDeleteActivityModal(btn) {
    const id = btn.getAttribute('data-id') || '';
    const title = btn.getAttribute('data-title') || 'this activity';
    const form = document.getElementById('deleteActivityForm');
    const modal = document.getElementById('deleteActivityModal');
    if (!form || !modal) return;

    form.action = '/activities-manage/' + encodeURIComponent(id);
    document.getElementById('deleteActivityTitle').textContent = 'Delete ' + title;
    document.getElementById('deleteActivityMessage').textContent = 'Delete "' + title + '"? It will be removed from the public Activities page and booking form. Activities with active upcoming bookings cannot be deleted.';

    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('activitySearch');
    const filter = document.getElementById('activityStatusFilter');
    const count = document.getElementById('activityCount');
    const noMatch = document.getElementById('activityNoMatch');
    const rows = Array.from(document.querySelectorAll('.activity-row'));

    function applyFilter() {
        const term = (search?.value || '').trim().toLowerCase();
        const status = filter?.value || 'all';
        let shown = 0;
        rows.forEach((row) => {
            const matchTerm = !term || (row.dataset.search || '').includes(term);
            const matchStatus = status === 'all' || row.dataset.status === status;
            const visible = matchTerm && matchStatus;
            row.hidden = !visible;
            if (visible) shown++;
        });
        if (noMatch) noMatch.hidden = rows.length === 0 || shown > 0;
        if (count) count.textContent = shown + ' ' + (shown === 1 ? 'activity' : 'activities');
    }

    search?.addEventListener('input', applyFilter);
    filter?.addEventListener('change', applyFilter);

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
