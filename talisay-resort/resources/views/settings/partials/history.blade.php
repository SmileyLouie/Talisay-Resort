@php
    $tz = config('app.timezone');
    $hSearch   = (string) request('h_search', '');
    $hActor    = (string) request('h_actor', '');
    $hDate     = (string) request('h_date', '');
    $hasFilters = $hSearch !== '' || $hActor !== '' || $hDate !== '';
@endphp

<div class="audit-head">
    <div>
        <h1 class="fm-title">{{ __('Activity history') }}</h1>
        <p class="fm-lead">{{ __('Automatic record of admin and staff actions — bookings accepted or updated, payments verified, rooms, cottages, activities, and settings changed — with exact date, time, actor, and full data.') }}</p>
    </div>
    <span class="audit-admin-badge">
        <i class="bi bi-shield-check"></i>
        <span>{{ __('Admin only') }}</span>
    </span>
</div>

<section class="audit-card">
    <form method="GET" action="{{ route('settings.index') }}" class="audit-filter-bar" id="auditFilterForm">
        <input type="hidden" name="tab" value="history">
        <div class="audit-search-wrap">
            <i class="bi bi-search"></i>
            <input type="text" id="auditSearchInput" name="h_search" value="{{ $hSearch }}" class="form-control-clean" placeholder="{{ __('Search reference, room, staff, or data...') }}">
        </div>
        <select name="h_actor" class="form-select-clean" aria-label="{{ __('Performed by') }}" onchange="this.form.submit()">
            <option value="">{{ __('All admin & staff') }}</option>
            @foreach($auditActors as $actor)
                <option value="{{ $actor->id }}" {{ $hActor === (string) $actor->id ? 'selected' : '' }}>
                    {{ $actor->name }} ({{ ucfirst($actor->role) }})
                </option>
            @endforeach
        </select>
        <input type="date" name="h_date" value="{{ $hDate }}" class="form-control-clean audit-date-input" aria-label="{{ __('Filter by date') }}" title="{{ __('Filter by date') }}" onchange="this.form.submit()">
        @if($hasFilters)
            <a href="{{ route('settings.index', ['tab' => 'history']) }}" class="res-clear">{{ __('Clear') }}</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="table-clean audit-table">
            <thead>
                <tr>
                    <th style="width: 155px;">{{ __('Date & time') }}</th>
                    <th style="width: 185px;">{{ __('Performed by') }}</th>
                    <th style="width: 215px;">{{ __('Action') }}</th>
                    <th>{{ __('Target & details') }}</th>
                    <th style="width: 96px;" class="text-end">{{ __('Record') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($auditLogs as $log)
                    @php
                        $actorName  = $log->user?->name ?? 'System';
                        $actorRole  = $log->user?->role ? ucfirst($log->user->role) : 'Automated';
                        $actorEmail = $log->user?->email ?? '';
                        $roleClass  = match ($log->user?->role) {
                            'admin'   => 'is-admin',
                            'staff'   => 'is-staff',
                            'tourist' => 'is-guest',
                            default   => 'is-system',
                        };
                        $catKey     = $log->categoryKey();
                        $catLabel   = $log->categoryLabel();
                        $createdAt  = $log->created_at?->timezone($tz);
                        $dateStr    = $createdAt ? $createdAt->format('m/d/Y') : '—';
                        $timeStr    = $createdAt ? $createdAt->format('g:i:s A') : '';
                        $changes    = $log->changedFields();
                        $payload    = [
                            'id'          => $log->id,
                            'date'        => $dateStr,
                            'time'        => $timeStr,
                            'actor_name'  => $actorName,
                            'actor_role'  => $actorRole,
                            'actor_email' => $actorEmail,
                            'action'      => $log->actionLabel(),
                            'action_key'  => $log->action,
                            'category'    => $catLabel,
                            'target'      => $log->targetSummary(),
                            'model_type'  => $log->model_type ? class_basename($log->model_type) : 'System',
                            'model_id'    => $log->model_id,
                            'changes'     => $changes,
                            'old_values'  => $log->old_values,
                            'new_values'  => $log->new_values,
                        ];
                    @endphp
                    <tr>
                        <td>
                            <div class="audit-dt">
                                <strong>{{ $dateStr }}</strong>
                                <span>{{ $timeStr }}</span>
                            </div>
                        </td>
                        <td>
                            <div class="audit-actor">
                                <strong>{{ $actorName }}</strong>
                                <span class="audit-role-pill {{ $roleClass }}">{{ $actorRole }}</span>
                            </div>
                        </td>
                        <td>
                            <div class="audit-action-cell">
                                <span class="audit-cat-pill is-{{ $catKey }}">{{ $catLabel }}</span>
                                <strong>{{ $log->actionLabel() }}</strong>
                            </div>
                        </td>
                        <td>
                            <div class="audit-target-cell">
                                <strong>{{ $log->targetSummary() }}</strong>
                                <span>{{ $log->changeSummary() }}</span>
                            </div>
                        </td>
                        <td class="text-end">
                            <button type="button"
                                    class="btn-secondary-clean audit-view-btn"
                                    data-audit='@json($payload)'>
                                <i class="bi bi-eye"></i>
                                <span>{{ __('View') }}</span>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="audit-empty">
                            <i class="bi bi-clock-history"></i>
                            <strong>{{ __('No activity records found') }}</strong>
                            <span>{{ $hasFilters ? __('Try adjusting your filters or clearing the search.') : __('Admin and staff actions will appear here automatically.') }}</span>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($auditLogs && $auditLogs->hasPages())
        <div class="audit-pagination">
            <span class="audit-page-info">
                {{ __('Showing :from–:to of :total records', [
                    'from' => $auditLogs->firstItem() ?? 0,
                    'to' => $auditLogs->lastItem() ?? 0,
                    'total' => $auditLogs->total(),
                ]) }}
            </span>
            <div>{{ $auditLogs->links() }}</div>
        </div>
    @endif
</section>

<div class="modal fade" id="auditDetailModal" tabindex="-1" aria-labelledby="auditDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content audit-modal-content">
            <div class="modal-header audit-modal-head">
                <div>
                    <h2 class="modal-title" id="auditDetailTitle">{{ __('Activity record') }}</h2>
                    <p id="auditDetailSub" class="audit-modal-sub"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body audit-modal-body">
                <div class="audit-meta-grid">
                    <div>
                        <span>{{ __('Date & time') }}</span>
                        <strong id="adDateTime">—</strong>
                    </div>
                    <div>
                        <span>{{ __('Performed by') }}</span>
                        <strong id="adActor">—</strong>
                        <em id="adActorMeta"></em>
                    </div>
                    <div>
                        <span>{{ __('Category') }}</span>
                        <strong id="adCategory">—</strong>
                    </div>
                    <div>
                        <span>{{ __('Target record') }}</span>
                        <strong id="adTarget">—</strong>
                        <em id="adModelMeta"></em>
                    </div>
                </div>

                <div class="audit-detail-block">
                    <h3>{{ __('Recorded changes') }}</h3>
                    <div class="table-responsive audit-diff-wrap">
                        <table class="table-clean audit-diff-table">
                            <thead>
                                <tr>
                                    <th style="width: 28%;">{{ __('Field') }}</th>
                                    <th style="width: 36%;">{{ __('Before') }}</th>
                                    <th style="width: 36%;">{{ __('After') }}</th>
                                </tr>
                            </thead>
                            <tbody id="adChangesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer audit-modal-foot">
                <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const filterForm = document.getElementById('auditFilterForm');
    const searchInput = document.getElementById('auditSearchInput');
    if (filterForm && searchInput) {
        let timer = null;
        searchInput.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => filterForm.submit(), 400);
        });
    }

    const modalEl = document.getElementById('auditDetailModal');
    if (!modalEl) return;

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    document.querySelectorAll('.audit-view-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-audit') || '{}');
            } catch (e) {
                return;
            }

            document.getElementById('auditDetailTitle').textContent = data.action || 'Activity record';
            document.getElementById('auditDetailSub').textContent = 'Record #' + (data.id || '') + ' · ' + (data.action_key || '');
            document.getElementById('adDateTime').textContent = (data.date || '—') + (data.time ? ' · ' + data.time : '');
            document.getElementById('adActor').textContent = data.actor_name || 'System';
            document.getElementById('adActorMeta').textContent = [data.actor_role, data.actor_email].filter(Boolean).join(' · ');
            document.getElementById('adCategory').textContent = data.category || '—';
            document.getElementById('adTarget').textContent = data.target || '—';
            document.getElementById('adModelMeta').textContent = (data.model_type || 'System') + (data.model_id ? ' #' + data.model_id : '');

            const tbody = document.getElementById('adChangesBody');
            const changes = Array.isArray(data.changes) ? data.changes : [];
            if (changes.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">No field-level diff recorded for this event.</td></tr>';
            } else {
                tbody.innerHTML = changes.map((row) => `
                    <tr>
                        <td><strong>${escapeHtml(row.field)}</strong></td>
                        <td><span class="audit-val-old">${escapeHtml(row.before)}</span></td>
                        <td><span class="audit-val-new">${escapeHtml(row.after)}</span></td>
                    </tr>
                `).join('');
            }

            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });
    });
})();
</script>
