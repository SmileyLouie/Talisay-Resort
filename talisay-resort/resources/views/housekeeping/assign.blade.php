@extends('layouts.app')

@section('title', 'Assign Housekeeping - Talisay Smart Tourism')

@section('content')
<div class="hk-page">
    <div class="res-head">
        <div>
            <h1>{{ __('Assign housekeeping') }}</h1>
            <p>{{ __('Create cleaning tasks and assign them to housekeeping staff. Staff cannot assign tasks themselves.') }}</p>
        </div>
    </div>

    <div class="unit-stats dash-stats hk-stats">
        <div>
            <span>{{ __('Needs cleaning') }}</span>
            <strong class="{{ ($stats['needs_cleaning'] ?? 0) > 0 ? 'is-warn' : 'is-good' }}">{{ $stats['needs_cleaning'] }}</strong>
            <em>{{ __('Dirty / requested units') }}</em>
        </div>
        <div>
            <span>{{ __('Pending requests') }}</span>
            <strong class="{{ ($stats['pending_requests'] ?? 0) > 0 ? 'is-warn' : '' }}">{{ $stats['pending_requests'] }}</strong>
            <em>{{ __('Awaiting assign') }}</em>
        </div>
        <div>
            <span>{{ __('In progress') }}</span>
            <strong>{{ $stats['in_progress_tasks'] }}</strong>
            <em>{{ __('Active cleaning') }}</em>
        </div>
        <div>
            <span>{{ __('Open tasks') }}</span>
            <strong>{{ $tasks->total() }}</strong>
            <em>{{ __('Not yet closed') }}</em>
        </div>
    </div>

    <div class="rpt-grid hk-tasks-grid">
        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Create / assign task') }}</h2>
                    <p>{{ __('Start a cleaning job and assign it to staff.') }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('housekeeping.tasks.store') }}" class="fin-form hk-task-form" id="hkCreateTaskForm">
                @csrf
                @php
                    $activeUnitId = $recommendedUnitId ?? $focusUnit ?? $units->first()?->id;
                    $initialReq = $activeUnitId ? ($pendingByUnit[$activeUnitId] ?? null) : null;
                    $activeUnit = $units->firstWhere('id', $activeUnitId);
                    $initialCategory = $initialReq['service_type'] ?? array_key_first($services);
                    $initialPriority = $initialReq['priority'] ?? 'normal';
                    $initialTitle = $initialReq
                        ? ($initialReq['service_label'].' — '.($activeUnit?->unit_number ?? ''))
                        : (($services[$initialCategory] ?? 'General Room Cleaning').($activeUnit ? ' — '.$activeUnit->unit_number : ''));
                @endphp
                <input type="hidden" name="housekeeping_request_id" id="hkTaskRequestId" value="{{ $initialReq['request_id'] ?? '' }}">
                <input type="hidden" name="booking_id" id="hkTaskBookingId" value="{{ $initialReq['booking_id'] ?? '' }}">
                <div class="manual-row">
                    <label>{{ __('Room / cottage') }}</label>
                    <select name="accommodation_unit_id" id="hkTaskUnit" class="form-select-clean" required>
                        @foreach($units as $unit)
                            @php
                                $unitHint = in_array($unit->housekeeping_status, ['requested', 'dirty'], true)
                                    ? ' — '.ucfirst($unit->housekeeping_status)
                                    : '';
                            @endphp
                            <option value="{{ $unit->id }}"
                                    data-unit-name="{{ $unit->unit_number }}"
                                    @selected((int) $activeUnitId === (int) $unit->id)>
                                {{ $unit->unit_number }} ({{ $unit->unit_type }}){{ $unitHint }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="manual-row">
                    <label>{{ __('Assign to') }}</label>
                    <select name="assigned_to" id="hkTaskStaff" class="form-select-clean">
                        <option value="">{{ __('Auto-assign (least busy)') }}</option>
                        @foreach($staff as $s)
                            <option value="{{ $s->id }}" @selected($recommendedStaff && (int) $recommendedStaff->id === (int) $s->id)>
                                {{ $s->name }}{{ $recommendedStaff && (int) $recommendedStaff->id === (int) $s->id ? ' (Auto)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="manual-row">
                    <label>{{ __('Category') }}</label>
                    <select name="category" id="hkTaskCategory" class="form-select-clean">
                        @foreach($services as $key => $label)
                            <option value="{{ $key }}" @selected($initialCategory === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="manual-row">
                    <label>{{ __('Title') }}</label>
                    <input type="text" name="title" id="hkTaskTitle" class="form-control-clean" value="{{ $initialTitle }}" required>
                </div>
                <div class="manual-split">
                    <div class="manual-row">
                        <label>{{ __('Priority') }}</label>
                        <select name="priority" id="hkTaskPriority" class="form-select-clean">
                            @foreach($priorities as $key => $label)
                                <option value="{{ $key }}" @selected($initialPriority === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="manual-row">
                        <label>{{ __('Deadline') }}</label>
                        <input type="datetime-local" name="due_at" class="form-control-clean">
                    </div>
                </div>
                <div class="manual-row">
                    <label class="hk-check"><input type="checkbox" name="requires_inspection" value="1" checked> {{ __('Requires inspection') }}</label>
                </div>
                <div class="manual-row">
                    <label>{{ __('Description') }}</label>
                    <textarea name="description" id="hkTaskDescription" class="form-control-clean" rows="2">{{ $initialReq['notes'] ?? '' }}</textarea>
                </div>
                <button class="btn-ocean" type="submit">{{ __('Create task') }}</button>
            </form>
        </section>

        <section class="rpt-panel">
            <div class="rpt-panel-head">
                <div>
                    <h2>{{ __('Open task board') }}</h2>
                    <p>{{ __('Reassign staff to open cleaning jobs.') }}</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table-clean">
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Unit') }}</th>
                            <th>{{ __('Priority') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Assign to') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($tasks as $task)
                        <tr class="{{ $focusTask === $task->id ? 'is-focus' : '' }}">
                            <td>
                                <strong>{{ $task->task_code }}</strong>
                                <div class="hk-sub">{{ $task->title }}</div>
                            </td>
                            <td>{{ $task->unit?->unit_number }}</td>
                            <td><span class="hk-priority hk-priority-{{ $task->priority }}">{{ $task->priority }}</span></td>
                            <td><span class="hk-pill hk-{{ $task->status }}">{{ str_replace('_', ' ', $task->status) }}</span></td>
                            <td>
                                <form method="POST" action="{{ route('housekeeping.tasks.assign', $task) }}" class="hk-inline-form">
                                    @csrf
                                    <select name="assigned_to" class="form-select-clean" onchange="this.form.submit()">
                                        <option value="">{{ __('Assign…') }}</option>
                                        @foreach($staff as $s)
                                            <option value="{{ $s->id }}" @selected((int)$task->assigned_to === (int)$s->id)>{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="hk-empty">
                                    <i class="bi bi-clipboard-check"></i>
                                    <strong>{{ __('No open tasks') }}</strong>
                                    <span>{{ __('Create a task or assign a guest request below.') }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $tasks->links() }}
        </section>
    </div>

    <section class="rpt-panel" style="margin-top:14px;">
        <div class="rpt-panel-head">
            <div>
                <h2>{{ __('Guest requests awaiting assignment') }}</h2>
                <p>{{ __('Turn a guest request into a staff task.') }}</p>
            </div>
            <details class="hk-create">
                <summary class="btn-secondary-clean">{{ __('Create from checked-in booking') }}</summary>
                <form method="POST" action="{{ route('housekeeping.requests.store') }}" enctype="multipart/form-data" class="fin-form hk-create-form">
                    @csrf
                    <div class="manual-row">
                        <label>{{ __('Checked-in booking') }}</label>
                        <select name="booking_id" class="form-select-clean" required>
                            <option value="">{{ __('Select booking') }}</option>
                            @foreach($checkedInBookings as $b)
                                <option value="{{ $b->id }}">{{ $b->reference_no }} — {{ $b->user?->name }} ({{ $b->accommodationUnit?->unit_number }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="manual-row">
                        <label>{{ __('Service') }}</label>
                        <select name="service_type" class="form-select-clean" required>
                            @foreach($services as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="manual-row">
                        <label>{{ __('Priority') }}</label>
                        <select name="priority" class="form-select-clean">
                            @foreach($priorities as $key => $label)
                                <option value="{{ $key }}" @selected($key === 'normal')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="manual-row">
                        <label>{{ __('Notes') }}</label>
                        <textarea name="notes" class="form-control-clean" rows="2"></textarea>
                    </div>
                    <button class="btn-ocean" type="submit">{{ __('Submit request') }}</button>
                </form>
            </details>
        </div>

        <div class="table-responsive">
            <table class="table-clean">
                <thead>
                    <tr>
                        <th>{{ __('Ref') }}</th>
                        <th>{{ __('Guest') }}</th>
                        <th>{{ __('Unit') }}</th>
                        <th>{{ __('Service') }}</th>
                        <th>{{ __('Priority') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('When') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($requests as $req)
                    <tr class="{{ $focusRequest === $req->id ? 'is-focus' : '' }}">
                        <td class="font-monospace fw-semibold">{{ $req->reference_no }}</td>
                        <td>{{ $req->guest?->name }}</td>
                        <td>{{ $req->unit?->unit_number }}</td>
                        <td>{{ $req->serviceLabel() }}</td>
                        <td><span class="hk-priority hk-priority-{{ $req->priority }}">{{ $req->priority }}</span></td>
                        <td><span class="hk-pill hk-{{ $req->status }}">{{ $req->status }}</span></td>
                        <td>{{ $req->created_at?->diffForHumans() }}</td>
                        <td>
                            <form method="POST" action="{{ route('housekeeping.tasks.store') }}" class="hk-inline-form">
                                @csrf
                                <input type="hidden" name="housekeeping_request_id" value="{{ $req->id }}">
                                <input type="hidden" name="accommodation_unit_id" value="{{ $req->accommodation_unit_id }}">
                                <input type="hidden" name="booking_id" value="{{ $req->booking_id }}">
                                <input type="hidden" name="category" value="{{ $req->service_type }}">
                                <input type="hidden" name="title" value="{{ $req->serviceLabel() }} — {{ $req->unit?->unit_number }}">
                                <input type="hidden" name="description" value="{{ $req->notes }}">
                                <input type="hidden" name="priority" value="{{ $req->priority }}">
                                <select name="assigned_to" class="form-select-clean">
                                    <option value="">{{ __('Auto-assign') }}</option>
                                    @foreach($staff as $s)
                                        <option value="{{ $s->id }}" @selected($recommendedStaff && (int) $recommendedStaff->id === (int) $s->id)>{{ $s->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-secondary-clean" type="submit">{{ __('Assign') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="hk-empty">
                                <i class="bi bi-bell"></i>
                                <strong>{{ __('No open guest requests') }}</strong>
                                <span>{{ __('Checked-in guest requests will appear here for assignment.') }}</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </section>
</div>

<style>
.hk-page { display:flex; flex-direction:column; gap:0; }
.hk-stats { margin-bottom:14px; }
.hk-sub { font-size:12px; color:var(--admin-muted); margin-top:2px; }
.hk-empty {
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    gap:6px; text-align:center; padding:28px 16px; color:var(--admin-muted);
}
.hk-empty i { font-size:22px; color:#94a3b8; }
.hk-empty strong { color:var(--admin-ink); font-size:14px; font-weight:650; }
.hk-empty span { font-size:12.5px; max-width:280px; line-height:1.45; }
.hk-pill {
    display:inline-flex; align-items:center; color:#fff; border-radius:999px;
    padding:3px 9px; font-size:11px; font-weight:700; text-transform:capitalize;
}
.hk-priority {
    display:inline-flex; align-items:center; border-radius:999px; padding:2px 8px;
    font-size:11px; font-weight:700; text-transform:capitalize; background:#f1f5f9; color:#475569;
}
.hk-priority-urgent, .hk-priority-high { background:#fff1f2; color:#be123c; }
.hk-priority-normal { background:#eff6ff; color:#1d4ed8; }
.hk-priority-low { background:#f8fafc; color:#64748b; }
.hk-pill.hk-approved, .hk-pill.hk-completed { background:#16a34a; }
.hk-pill.hk-pending, .hk-pill.hk-requested { background:#ea580c; }
.hk-pill.hk-in_progress, .hk-pill.hk-accepted { background:#ca8a04; color:#111 !important; }
.hk-pill.hk-inspection_required, .hk-pill.hk-assigned { background:#2563eb; }
.hk-pill.hk-rejected, .hk-pill.hk-cancelled { background:#64748b; }
.hk-create { position:relative; }
.hk-create > summary { list-style:none; cursor:pointer; }
.hk-create > summary::-webkit-details-marker { display:none; }
.hk-create-form, .hk-task-form { padding:0 16px 16px; }
.hk-inline-form { display:inline-flex; gap:6px; align-items:center; flex-wrap:wrap; }
.hk-inline-form .form-select-clean { max-width:150px; }
.hk-check { display:inline-flex; align-items:center; gap:8px; font-weight:600; }
tr.is-focus td { background:#eff6ff; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pendingByUnit = @json($pendingByUnit ?? []);
    const serviceLabels = @json($services ?? []);
    const unitSel = document.getElementById('hkTaskUnit');
    const catSel = document.getElementById('hkTaskCategory');
    const titleInput = document.getElementById('hkTaskTitle');
    const prioSel = document.getElementById('hkTaskPriority');
    const descInput = document.getElementById('hkTaskDescription');
    const reqInput = document.getElementById('hkTaskRequestId');
    const bookingInput = document.getElementById('hkTaskBookingId');

    if (!unitSel || !catSel || !titleInput) return;

    let titleEdited = false;
    titleInput.addEventListener('input', () => { titleEdited = true; });

    function unitName() {
        const opt = unitSel.options[unitSel.selectedIndex];
        return opt ? (opt.dataset.unitName || opt.textContent.trim()) : '';
    }

    function syncFromUnit() {
        const uid = unitSel.value;
        const req = pendingByUnit[uid] || null;
        if (req) {
            if (reqInput) reqInput.value = req.request_id || '';
            if (bookingInput) bookingInput.value = req.booking_id || '';
            if (req.service_type && catSel.querySelector('option[value="' + req.service_type + '"]')) {
                catSel.value = req.service_type;
            }
            if (prioSel && req.priority) prioSel.value = req.priority;
            if (descInput) descInput.value = req.notes || '';
            titleInput.value = (req.service_label || serviceLabels[catSel.value] || 'Housekeeping') + ' — ' + unitName();
            titleEdited = false;
        } else {
            if (reqInput) reqInput.value = '';
            if (bookingInput) bookingInput.value = '';
            if (!titleEdited) {
                titleInput.value = (serviceLabels[catSel.value] || 'General Room Cleaning') + ' — ' + unitName();
            }
        }
    }

    unitSel.addEventListener('change', syncFromUnit);
    catSel.addEventListener('change', function () {
        if (!titleEdited) {
            titleInput.value = (serviceLabels[catSel.value] || 'General Room Cleaning') + ' — ' + unitName();
        }
    });
});
</script>
@endsection
