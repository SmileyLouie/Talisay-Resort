@php
    $visibleModules = \App\Models\StaffPermission::visibleModules();
    $actionLabels = [
        'view'                => 'View',
        'create'              => 'Create',
        'edit'                => 'Edit',
        'confirm'             => 'Confirm',
        'cancel'              => 'Cancel',
        'check_in_out'        => 'Check in/out',
        'delete'              => 'Delete',
        'verify'              => 'Verify',
        'update'              => 'Update',
        'refund'              => 'Refund',
        'toggle_availability' => 'Availability',
        'manage'              => 'Manage',
        'export'              => 'Export',
    ];
    $openCreateRole = $errors->any() && ! old('editing_id');
@endphp

<style>
    .role-table-wrap td { vertical-align: middle; }
    .role-mod-badges { display: flex; flex-wrap: wrap; gap: 6px; }
    .role-mod-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11.5px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 999px;
        background: #f0f9ff;
        color: #0369a1;
        border: 1px solid #bae6fd;
        white-space: nowrap;
    }
    .role-limit-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11.5px;
        font-weight: 600;
        color: #334155;
        white-space: nowrap;
    }
    .role-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11.5px;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 999px;
        white-space: nowrap;
    }
    .role-status-pill.is-active { background: #ecfdf5; color: #059669; }
    .role-status-pill.is-inactive { background: #f1f5f9; color: #64748b; }

    /* Modal sizing & scroll fix */
    .modal-dialog.role-modal-dialog {
        max-width: 740px;
        margin: 1.25rem auto;
        height: calc(100vh - 2.5rem);
        display: flex;
        align-items: center;
    }
    .role-modal-content {
        width: 100%;
        max-height: calc(100vh - 2.5rem);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border-radius: 16px !important;
    }
    .role-modal-form {
        display: flex;
        flex-direction: column;
        min-height: 0;
        max-height: calc(100vh - 2.5rem);
        flex: 1 1 auto;
        overflow: hidden;
    }
    .role-modal-form .modal-header {
        flex-shrink: 0;
        padding: 18px 22px 14px;
        border-bottom: 1px solid #eef2f7;
    }
    .role-modal-form .modal-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        padding: 18px 22px;
    }
    .role-modal-form .manual-foot {
        flex-shrink: 0;
        margin-top: 0;
        padding: 14px 22px;
        border-top: 1px solid #eef2f7;
        background: #ffffff;
    }

    /* Clean 2-col modal form layout */
    .role-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 16px;
        margin-bottom: 16px;
    }
    .role-form-grid .role-span-2 { grid-column: 1 / -1; }
    .role-field label {
        display: block;
        font-size: 12px;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 5px;
    }
    .role-field .role-hint {
        display: block;
        font-size: 11px;
        font-weight: 400;
        color: #64748b;
        margin-top: 3px;
    }
    .role-options-box {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 12px 14px;
        border-radius: 12px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        margin-bottom: 18px;
    }
    .role-option-item {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        font-size: 12.5px;
        font-weight: 500;
        color: #334155;
        cursor: pointer;
        margin: 0;
    }
    .role-option-item input { margin: 0; width: 15px; height: 15px; accent-color: #0284c7; }

    .role-section-label {
        font-size: 12.5px;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 4px;
    }
    .role-section-sub {
        font-size: 11.5px;
        color: #64748b;
        margin-bottom: 12px;
    }
    .role-mod-matrix {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        width: 100%;
    }
    .role-mod-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 13px;
        background: #f8fafc;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .role-mod-card.is-enabled {
        border-color: #38bdf8;
        background: #f0f9ff;
    }
    .role-mod-toggle {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12.5px;
        font-weight: 700;
        color: #0f172a;
        cursor: pointer;
        margin: 0;
    }
    .role-mod-toggle input { margin: 0; width: 15px; height: 15px; accent-color: #0284c7; }
    .role-mod-desc {
        font-size: 11px;
        color: #64748b;
        margin: 4px 0 0 23px;
        line-height: 1.4;
    }
    .role-mod-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 10px;
        padding-left: 23px;
    }
    .role-mod-card:not(.is-enabled) .role-mod-actions {
        opacity: 0.42;
        pointer-events: none;
    }
    .role-act-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11.5px;
        font-weight: 500;
        padding: 4px 9px;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #334155;
        cursor: pointer;
        margin: 0;
    }
    .role-act-chip input { margin: 0; accent-color: #0284c7; }

    @media (max-width: 640px) {
        .role-form-grid, .role-mod-matrix { grid-template-columns: 1fr; }
    }

    html[data-theme="dark"] .role-mod-badge { background: rgba(14, 165, 233, 0.14); color: #7dd3fc; border-color: rgba(56, 189, 248, 0.3); }
    html[data-theme="dark"] .role-limit-pill { color: #cbd5e1; }
    html[data-theme="dark"] .role-status-pill.is-active { background: rgba(16, 185, 129, 0.14); color: #34d399; }
    html[data-theme="dark"] .role-status-pill.is-inactive { background: #1e293b; color: #94a3b8; }
    html[data-theme="dark"] .role-modal-form .modal-header { border-color: #2c3440; }
    html[data-theme="dark"] .role-modal-form .manual-foot { border-color: #2c3440; background: #181f28; }
    html[data-theme="dark"] .role-field label, html[data-theme="dark"] .role-section-label { color: #e2e8f0; }
    html[data-theme="dark"] .role-field .role-hint, html[data-theme="dark"] .role-section-sub { color: #94a3b8; }
    html[data-theme="dark"] .role-options-box { background: #141a22; border-color: #2c3440; }
    html[data-theme="dark"] .role-option-item { color: #cbd5e1; }
    html[data-theme="dark"] .role-mod-card { background: #1a2029; border-color: #2c3440; }
    html[data-theme="dark"] .role-mod-card.is-enabled { background: rgba(14, 165, 233, 0.12); border-color: #0284c7; }
    html[data-theme="dark"] .role-mod-toggle { color: #e2e8f0; }
    html[data-theme="dark"] .role-mod-desc { color: #94a3b8; }
    html[data-theme="dark"] .role-act-chip { background: #11161d; border-color: #334155; color: #cbd5e1; }
</style>

<div class="res-head" style="margin-bottom: 1rem;">
    <div>
        <h1 class="fm-title mb-1">Staff Roles</h1>
        <p class="fm-lead mb-0">Add new staff jobs and configure their default department, staff limit, and module permissions. Changes sync directly to Staff Role Management.</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ route('tasks.staff') }}" class="btn-secondary-clean">
            <i class="bi bi-people"></i>
            <span>Staff Role Management</span>
        </a>
        <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createStaffRoleModal">
            <i class="bi bi-plus-lg"></i>
            <span>Add job role</span>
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

<div class="fm-table-wrap role-table-wrap mb-4">
    <div class="table-responsive">
        <table class="table-clean">
            <thead>
                <tr>
                    <th style="min-width: 210px;">Job / Role</th>
                    <th style="min-width: 130px;">Department</th>
                    <th>Module Access</th>
                    <th style="min-width: 140px;">Staff Limit</th>
                    <th style="width: 90px;">Status</th>
                    <th style="width: 130px;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $role)
                    @php
                        $assignedCount = $role->assignedStaffCount();
                        $roleModules = is_array($role->modules) ? $role->modules : [];
                    @endphp
                    <tr>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $role->name }}</div>
                            <div class="text-xs text-slate-500">{{ $role->position }}</div>
                            @if($role->description)
                                <div class="text-[11px] text-slate-400 mt-0.5">{{ \Illuminate\Support\Str::limit($role->description, 85) }}</div>
                            @endif
                        </td>
                        <td class="text-xs font-medium text-slate-700">{{ $role->department }}</td>
                        <td>
                            <div class="role-mod-badges">
                                @forelse($roleModules as $modKey => $acts)
                                    @if(isset($visibleModules[$modKey]))
                                        <span class="role-mod-badge" title="{{ implode(', ', array_map(fn ($a) => $actionLabels[$a] ?? ucfirst($a), (array) $acts)) }}">
                                            <i class="bi {{ $visibleModules[$modKey]['icon'] }}"></i>
                                            {{ $visibleModules[$modKey]['name'] }} ({{ count((array) $acts) }})
                                        </span>
                                    @endif
                                @empty
                                    <span class="text-xs text-slate-400">No modules</span>
                                @endforelse
                            </div>
                        </td>
                        <td>
                            <div class="role-limit-pill">
                                <i class="bi {{ $role->allow_multiple ? 'bi-people' : 'bi-person' }} text-slate-400"></i>
                                <span>{{ $role->allow_multiple ? 'Multiple allowed' : 'Single holder' }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">{{ $assignedCount }} currently assigned</div>
                        </td>
                        <td>
                            <span class="role-status-pill {{ $role->is_active ? 'is-active' : 'is-inactive' }}">
                                {{ $role->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end whitespace-nowrap">
                            <button type="button" class="btn-secondary-clean btn-sm"
                                style="padding: 5px 12px; font-size: 12px;"
                                data-bs-toggle="modal"
                                data-bs-target="#editStaffRoleModal{{ $role->id }}">
                                Edit
                            </button>
                            @if(! $role->is_system)
                                <form method="POST" action="{{ route('maintenance.destroy', ['roles', $role->id]) }}" class="d-inline ms-2"
                                    onsubmit="return confirm('Remove this job role?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-link-danger text-xs">Remove</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-xs text-slate-400 py-4">No staff job roles yet. Click "Add job role" to create one.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Create Staff Role Modal --}}
<div class="modal fade" id="createStaffRoleModal" tabindex="-1" aria-labelledby="createStaffRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered role-modal-dialog">
        <div class="modal-content role-modal-content">
            <form method="POST" action="{{ route('maintenance.store', 'roles') }}" class="role-modal-form">
                @csrf
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0" id="createStaffRoleModalLabel">Add job role</h5>
                        <p class="fm-lead mb-0 text-xs mt-0.5">New job roles appear right away in Staff Role Management.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="role-form-grid">
                        <div class="role-field">
                            <label>Job / Role name <span class="req-star">*</span></label>
                            <input type="text" name="name" value="{{ $openCreateRole ? old('name', '') : '' }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required placeholder="Job role name">
                            <span class="role-hint">Shown in the Staff Role Management dropdown.</span>
                        </div>
                        <div class="role-field">
                            <label>Position title <span class="req-star">*</span></label>
                            <input type="text" name="position" value="{{ $openCreateRole ? old('position', '') : '' }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required placeholder="Position title">
                            <span class="role-hint">Displayed on the staff member's profile.</span>
                        </div>
                        <div class="role-field">
                            <label>Department <span class="req-star">*</span></label>
                            <input type="text" name="department" value="{{ $openCreateRole ? old('department', '') : '' }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required placeholder="Department">
                        </div>
                        <div class="role-field">
                            <label>Description</label>
                            <input type="text" name="description" value="{{ $openCreateRole ? old('description', '') : '' }}" maxlength="500" class="form-control-clean text-xs" placeholder="Short summary of responsibilities">
                        </div>
                    </div>

                    <div class="role-options-box">
                        <label class="role-option-item">
                            <input type="hidden" name="allow_multiple" value="0">
                            <input type="checkbox" name="allow_multiple" value="1" {{ ($openCreateRole ? old('allow_multiple') : false) ? 'checked' : '' }}>
                            <span>Allow multiple staff members to hold this job</span>
                        </label>
                        <label class="role-option-item">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ ($openCreateRole ? old('is_active', true) : true) ? 'checked' : '' }}>
                            <span>Active (available when adding or editing staff)</span>
                        </label>
                    </div>

                    <div class="role-section-label">Module access <span class="req-star">*</span></div>
                    <div class="role-section-sub">Choose which portal modules and actions this job role can access.</div>
                    <div class="role-mod-matrix">
                        @foreach($visibleModules as $modKey => $mod)
                            @php
                                $oldMod = $openCreateRole ? old("modules.{$modKey}") : null;
                                $isChecked = is_array($oldMod) && ! empty($oldMod['enabled']);
                                $pickedActs = is_array($oldMod) ? (array) ($oldMod['actions'] ?? []) : $mod['default'];
                            @endphp
                            <div class="role-mod-card {{ $isChecked ? 'is-enabled' : '' }}" data-role-mod-card>
                                <label class="role-mod-toggle">
                                    <input type="checkbox" name="modules[{{ $modKey }}][enabled]" value="1" {{ $isChecked ? 'checked' : '' }} data-role-mod-toggle>
                                    <i class="bi {{ $mod['icon'] }} text-sky-600"></i>
                                    <span>{{ $mod['name'] }}</span>
                                </label>
                                <div class="role-mod-desc">{{ $mod['description'] }}</div>
                                <div class="role-mod-actions">
                                    @foreach($mod['actions'] as $act)
                                        <label class="role-act-chip">
                                            <input type="checkbox" name="modules[{{ $modKey }}][actions][]" value="{{ $act }}" {{ in_array($act, $pickedActs, true) ? 'checked' : '' }}>
                                            <span>{{ $actionLabels[$act] ?? ucfirst(str_replace('_', ' ', $act)) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-ocean">Save job role</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Staff Role Modals --}}
@foreach($rows as $role)
    @php
        $isEditingThis = (int) old('editing_id') === (int) $role->id;
        $roleModules = is_array($role->modules) ? $role->modules : [];
    @endphp
    <div class="modal fade" id="editStaffRoleModal{{ $role->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered role-modal-dialog">
            <div class="modal-content role-modal-content">
                <form method="POST" action="{{ route('maintenance.update', ['roles', $role->id]) }}" class="role-modal-form">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="editing_id" value="{{ $role->id }}">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title mb-0">Edit job role — {{ $role->name }}</h5>
                            <p class="fm-lead mb-0 text-xs mt-0.5">Update job details and default module permissions.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="role-form-grid">
                            <div class="role-field">
                                <label>Job / Role name <span class="req-star">*</span></label>
                                <input type="text" name="name" value="{{ $isEditingThis ? old('name', $role->name) : $role->name }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required>
                            </div>
                            <div class="role-field">
                                <label>Position title <span class="req-star">*</span></label>
                                <input type="text" name="position" value="{{ $isEditingThis ? old('position', $role->position) : $role->position }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required>
                            </div>
                            <div class="role-field">
                                <label>Department <span class="req-star">*</span></label>
                                <input type="text" name="department" value="{{ $isEditingThis ? old('department', $role->department) : $role->department }}" class="form-control-clean text-xs" minlength="2" maxlength="100" required>
                            </div>
                            <div class="role-field">
                                <label>Description</label>
                                <input type="text" name="description" value="{{ $isEditingThis ? old('description', $role->description) : $role->description }}" maxlength="500" class="form-control-clean text-xs">
                            </div>
                        </div>

                        <div class="role-options-box">
                            <label class="role-option-item">
                                <input type="hidden" name="allow_multiple" value="0">
                                <input type="checkbox" name="allow_multiple" value="1" {{ ($isEditingThis ? old('allow_multiple', $role->allow_multiple) : $role->allow_multiple) ? 'checked' : '' }}>
                                <span>Allow multiple staff members to hold this job</span>
                            </label>
                            <label class="role-option-item">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" {{ ($isEditingThis ? old('is_active', $role->is_active) : $role->is_active) ? 'checked' : '' }}>
                                <span>Active</span>
                            </label>
                            <label class="role-option-item">
                                <input type="hidden" name="sync_existing_staff" value="0">
                                <input type="checkbox" name="sync_existing_staff" value="1" checked>
                                <span>Apply updated permissions to staff currently holding this job</span>
                            </label>
                        </div>

                        <div class="role-section-label">Module access <span class="req-star">*</span></div>
                        <div class="role-section-sub">Toggle modules and choose the specific actions allowed for this role.</div>
                        <div class="role-mod-matrix">
                            @foreach($visibleModules as $modKey => $mod)
                                @php
                                    if ($isEditingThis) {
                                        $oldMod = old("modules.{$modKey}");
                                        $isChecked = is_array($oldMod) && ! empty($oldMod['enabled']);
                                        $pickedActs = is_array($oldMod) ? (array) ($oldMod['actions'] ?? []) : $mod['default'];
                                    } else {
                                        $isChecked = array_key_exists($modKey, $roleModules);
                                        $pickedActs = $isChecked ? (array) $roleModules[$modKey] : $mod['default'];
                                    }
                                @endphp
                                <div class="role-mod-card {{ $isChecked ? 'is-enabled' : '' }}" data-role-mod-card>
                                    <label class="role-mod-toggle">
                                        <input type="checkbox" name="modules[{{ $modKey }}][enabled]" value="1" {{ $isChecked ? 'checked' : '' }} data-role-mod-toggle>
                                        <i class="bi {{ $mod['icon'] }} text-sky-600"></i>
                                        <span>{{ $mod['name'] }}</span>
                                    </label>
                                    <div class="role-mod-desc">{{ $mod['description'] }}</div>
                                    <div class="role-mod-actions">
                                        @foreach($mod['actions'] as $act)
                                            <label class="role-act-chip">
                                                <input type="checkbox" name="modules[{{ $modKey }}][actions][]" value="{{ $act }}" {{ in_array($act, $pickedActs, true) ? 'checked' : '' }}>
                                                <span>{{ $actionLabels[$act] ?? ucfirst(str_replace('_', ' ', $act)) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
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

@push('scripts')
<script>
document.addEventListener('change', function (event) {
    const toggle = event.target.closest('[data-role-mod-toggle]');
    if (!toggle) return;
    const card = toggle.closest('[data-role-mod-card]');
    if (!card) return;
    card.classList.toggle('is-enabled', toggle.checked);
    if (toggle.checked) {
        const anyChecked = Array.from(card.querySelectorAll('.role-mod-actions input[type="checkbox"]')).some(cb => cb.checked);
        if (!anyChecked) {
            const viewCb = card.querySelector('.role-mod-actions input[value="view"]');
            if (viewCb) viewCb.checked = true;
        }
    }
});

@if($openCreateRole)
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('createStaffRoleModal');
    if (el && window.bootstrap) new bootstrap.Modal(el).show();
});
@elseif($errors->any() && old('editing_id'))
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('editStaffRoleModal{{ (int) old('editing_id') }}');
    if (el && window.bootstrap) new bootstrap.Modal(el).show();
});
@endif
</script>
@endpush
