<?php

namespace App\Http\Controllers;

use App\Support\SignupChecks;
use App\Models\AuditLog;
use App\Models\StaffPermission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WebStaffManagementController extends Controller
{
    /**
     * The staff member who already holds this job title, if any.
     */
    private function jobHolder(string $position, ?int $ignoreId = null): ?User
    {
        return User::where('role', 'staff')
            ->whereRaw('lower(trim(position)) = ?', [mb_strtolower(trim($position))])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();
    }

    /**
     * Some jobs (housekeeping) can be held by many staff at once.
     */
    private function jobAllowsMultiple(string $position): bool
    {
        foreach (StaffPermission::allPresets(false) as $preset) {
            if (mb_strtolower(trim((string) ($preset['position'] ?? ''))) === mb_strtolower(trim($position))) {
                return ! empty($preset['allow_multiple']);
            }
        }

        return false;
    }

    /**
     * Admin Staff Management Roster View with RBAC and Activity Audit Trail.
     */
    public function staffIndex(Request $request)
    {
        $tab = $request->get('tab', 'roster'); // roster | activity (rbac kept as alias of roster)
        if ($tab === 'rbac') {
            $tab = 'roster';
        }

        $staffQuery = User::where('role', 'staff')
                          ->with(['permissions']);

        if ($request->filled('search')) {
            $search = $request->search;
            $staffQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('staff_id', 'like', "%{$search}%")
                  ->orWhere('position', 'like', "%{$search}%")
                  ->orWhere('department', 'like', "%{$search}%");
            });
        }

        if ($request->filled('department')) {
            $staffQuery->where('department', $request->department);
        }

        if ($request->filled('status')) {
            $staffQuery->where('account_status', $request->status);
        }

        $staffMembers = $staffQuery->orderBy('name')->get();
        $modules      = StaffPermission::visibleModules();
        $presets      = StaffPermission::allPresets(true);

        $holdersByJob = User::where('role', 'staff')
            ->whereNotNull('position')
            ->orderBy('name')
            ->get(['id', 'name', 'position'])
            ->groupBy(fn ($u) => mb_strtolower(trim($u->position)));
        $takenPresets = collect($presets)
            ->map(function ($preset) use ($holdersByJob) {
                if (! empty($preset['allow_multiple'])) {
                    return null;
                }
                $holder = $holdersByJob->get(mb_strtolower($preset['position']))?->first();

                return $holder ? ['id' => $holder->id, 'name' => $holder->name] : null;
            })
            ->filter()
            ->all();

        // Activity Log query if on the activity tab
        $activityLogs = null;
        if ($tab === 'activity') {
            $logQuery = AuditLog::with('user')
                ->where(function ($q) {
                    $q->whereHas('user', fn($sq) => $sq->where('role', 'staff'))
                      ->orWhereIn('action', [
                          'staff_account_created',
                          'staff_permissions_updated',
                          'staff_duty_status_updated',
                          'staff_account_status_changed',
                          'staff_password_reset_by_admin',
                          'unauthorized_access_attempt',
                      ]);
                });

            if ($request->filled('staff_user_id')) {
                $logQuery->where('user_id', $request->staff_user_id);
            }

            if ($request->filled('action_filter')) {
                $logQuery->where('action', 'like', "%{$request->action_filter}%");
            }

            if ($request->filled('date_from')) {
                $logQuery->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $logQuery->whereDate('created_at', '<=', $request->date_to);
            }

            if ($request->filled('activity_search')) {
                $as = $request->activity_search;
                $logQuery->where(function ($q) use ($as) {
                    $q->where('action', 'like', "%{$as}%")
                      ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', "%{$as}%")->orWhere('staff_id', 'like', "%{$as}%"));
                });
            }

            $activityLogs = $logQuery->latest()->paginate(15)->withQueryString();
        }

        return view('staff.management', compact(
            'staffMembers',
            'tab',
            'modules',
            'presets',
            'takenPresets',
            'activityLogs'
        ));
    }

    /**
     * Store a newly created staff account with job assignment and RBAC permissions.
     */
    public function staffStore(Request $request)
    {
        $activePresets = StaffPermission::allPresets(true);
        $data = $request->validate([
            'first_name'     => ['required_without:name', 'nullable', 'string', 'max:80', SignupChecks::rule(fn ($v) => SignupChecks::who(SignupChecks::name($v, 'first name', false), true))],
            'middle_name'    => ['nullable', 'string', 'max:80', SignupChecks::rule(fn ($v) => SignupChecks::who(SignupChecks::name($v, 'middle name', false, true), true))],
            'last_name'      => ['required_without:name', 'nullable', 'string', 'max:80', SignupChecks::rule(fn ($v) => SignupChecks::who(SignupChecks::name($v, 'last name', false), true))],
            'name'           => ['required_without_all:first_name,last_name', 'nullable', 'string', 'max:255', SignupChecks::rule(fn ($v) => SignupChecks::who(SignupChecks::fullName($v), true))],
            'email'          => ['bail', 'required', 'string', 'email', 'max:255', User::uniqueActiveColumn('email'), SignupChecks::emailCheck(null, true)],
            'phone'          => ['nullable', 'string', 'max:20', new \App\Rules\PhoneNumber],
            'staff_id'       => ['nullable', 'string', 'max:50', User::uniqueActiveColumn('staff_id')],
            'preset'         => ['required_without:position', 'nullable', Rule::in(array_keys($activePresets))],
            'position'       => 'nullable|string|max:100',
            'department'     => 'required_with:position|nullable|string|max:100',
            'account_status' => 'nullable|in:active,inactive,on_leave,suspended',
            'duty_status'    => 'nullable|in:available,busy,on_leave,off_duty',
            'password'       => ['required', 'string', SignupChecks::password()],
            'modules'        => 'nullable|array',
        ], [
            'preset.required_without' => 'Choose a job for this staff member.',
            'preset.in'               => 'Choose a job from the list.',
        ]);

        if (filled($data['preset'] ?? null)) {
            $data['position'] = $activePresets[$data['preset']]['position'];
            $data['department'] = $activePresets[$data['preset']]['department'];
        }

        if (! $this->jobAllowsMultiple($data['position']) && ($holder = $this->jobHolder($data['position']))) {
            throw ValidationException::withMessages([
                filled($data['preset'] ?? null) ? 'preset' : 'position' => "{$holder->name} is already the {$data['position']}. Each job can only have one staff member.",
            ]);
        }

        $data['account_status'] = $data['account_status'] ?? 'active';
        $data['duty_status'] = $data['duty_status'] ?? 'available';

        if (filled($data['first_name'] ?? null) || filled($data['last_name'] ?? null)) {
            $data['name'] = collect([$data['first_name'] ?? null, $data['middle_name'] ?? null, $data['last_name'] ?? null])
                ->map(fn ($part) => trim((string) $part))
                ->filter()
                ->implode(' ');
        }

        // Auto-generate staff_id if empty
        $staffId = !empty($data['staff_id'])
            ? trim($data['staff_id'])
            : User::nextStaffId();

        $user = DB::transaction(function () use ($data, $staffId, $request) {
            $isActive = in_array($data['account_status'], ['active', 'on_leave']);

            $user = User::create([
                'name'           => $data['name'],
                'email'          => $data['email'],
                'phone'          => $data['phone'] ?? null,
                'staff_id'       => $staffId,
                'position'       => $data['position'],
                'department'     => $data['department'],
                'account_status' => $data['account_status'],
                'duty_status'    => $data['duty_status'],
                'role'           => 'staff',
                'is_active'      => $isActive,
                'password'       => Hash::make($data['password']),
            ]);

            $modulesInput = $this->grantModules(
                $user,
                $this->filterModulesForPosition((string) $user->position, $request->input('modules', []))
            );

            AuditLog::create([
                'user_id'    => Auth::id(),
                'action'     => 'staff_account_created',
                'model_type' => User::class,
                'model_id'   => $user->id,
                'new_values' => [
                    'name'       => $user->name,
                    'staff_id'   => $user->staff_id,
                    'position'   => $user->position,
                    'department' => $user->department,
                    'modules'    => array_keys($modulesInput),
                ],
            ]);

            return $user;
        });

        return redirect()->route('tasks.staff', ['tab' => 'roster'])
            ->with('success', "Staff account for {$user->name} ({$user->staff_id}) created successfully with assigned role permissions.");
    }

    /**
     * Update Staff Job Assignments, Department, and RBAC Permissions.
     */
    public function updatePermissions(Request $request, User $user)
    {
        if (!$user->isStaff()) {
            return back()->with('error', 'Permissions can only be assigned to staff accounts.');
        }

        $data = $request->validate([
            'staff_id'       => ['nullable', 'string', 'max:50', User::uniqueActiveColumn('staff_id', $user->id)],
            'position'       => 'required|string|max:100',
            'department'     => 'required|string|max:100',
            'account_status' => 'required|in:active,inactive,on_leave,suspended',
            'duty_status'    => 'nullable|in:available,busy,on_leave,off_duty',
            'modules'        => 'nullable|array',
        ]);

        $positionChanged = mb_strtolower(trim($data['position'])) !== mb_strtolower(trim((string) $user->position));
        if ($positionChanged && ! $this->jobAllowsMultiple($data['position']) && ($holder = $this->jobHolder($data['position'], $user->id))) {
            return back()->with('error', "{$holder->name} is already the {$data['position']}. Each job can only have one staff member.");
        }

        $oldValues = [
            'staff_id'       => $user->staff_id,
            'position'       => $user->position,
            'department'     => $user->department,
            'account_status' => $user->account_status,
            'modules'        => $user->assignedModules(),
        ];

        DB::transaction(function () use ($data, $user, $request, $oldValues) {
            $isActive = in_array($data['account_status'], ['active', 'on_leave']);

            $updateData = [
                'staff_id'       => ($data['staff_id'] ?? null) ?: $user->staff_id,
                'position'       => $data['position'],
                'department'     => $data['department'],
                'account_status' => $data['account_status'],
                'is_active'      => $isActive,
            ];

            if (!empty($data['duty_status'])) {
                $updateData['duty_status'] = $data['duty_status'];
            }

            $user->update($updateData);

            // Re-sync permissions
            $user->permissions()->delete();

            $modulesInput = $this->grantModules(
                $user,
                $this->filterModulesForPosition((string) $user->position, $request->input('modules', []))
            );

            AuditLog::create([
                'user_id'    => Auth::id(),
                'action'     => 'staff_permissions_updated',
                'model_type' => User::class,
                'model_id'   => $user->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'position'       => $user->position,
                    'department'     => $user->department,
                    'account_status' => $user->account_status,
                    'modules'        => array_keys($modulesInput),
                ],
            ]);
        });

        return back()->with('success', "Updated job assignments and role-based access control for {$user->name}.");
    }

    /**
     * Quick Update Staff Account Status (Active, Inactive, On Leave, Suspended).
     */
    public function updateAccountStatus(Request $request, User $user)
    {
        if (! $user->isStaff()) {
            return back()->with('error', 'Only staff accounts can be changed here.');
        }

        $data = $request->validate([
            'account_status' => 'required|in:active,inactive,on_leave,suspended',
        ]);

        $oldStatus = $user->account_status;
        $newStatus = $data['account_status'];
        $isActive  = in_array($newStatus, ['active', 'on_leave']);

        $user->update([
            'account_status' => $newStatus,
            'is_active'      => $isActive,
        ]);

        AuditLog::create([
            'user_id'    => Auth::id(),
            'action'     => 'staff_account_status_changed',
            'model_type' => User::class,
            'model_id'   => $user->id,
            'old_values' => ['account_status' => $oldStatus],
            'new_values' => ['account_status' => $newStatus, 'is_active' => $isActive],
        ]);

        $label = match ($newStatus) {
            'active'    => 'Activated',
            'inactive'  => 'Deactivated',
            'on_leave'  => 'marked On Leave',
            'suspended' => 'Suspended',
        };

        return back()->with('success', "Staff account for {$user->name} is now {$label}.");
    }

    /**
     * Admin Quick Reset of Staff Password.
     */
    public function resetStaffPassword(Request $request, User $user)
    {
        if (! $user->isStaff()) {
            return back()->with('error', 'Only staff passwords can be reset here.');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', SignupChecks::password()],
        ]);

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        AuditLog::create([
            'user_id'    => Auth::id(),
            'action'     => 'staff_password_reset_by_admin',
            'model_type' => User::class,
            'model_id'   => $user->id,
            'new_values' => ['staff_email' => $user->email],
        ]);

        return back()->with('success', "Password for {$user->name} ({$user->email}) has been successfully reset.");
    }

    /**
     * Update Staff Duty Status (Available, Busy, On Leave, Off Duty).
     */
    public function updateStaffDuty(Request $request, User $user)
    {
        if (! $user->isStaff()) {
            return back()->with('error', 'Only staff accounts have a duty status.');
        }

        $data = $request->validate([
            'duty_status' => 'required|in:available,busy,on_leave,off_duty',
            'duty_notes'  => 'nullable|string|max:500',
        ]);

        $oldStatus = $user->duty_status;
        $user->update($data);

        AuditLog::create([
            'user_id'    => Auth::id(),
            'action'     => 'staff_duty_status_updated',
            'model_type' => User::class,
            'model_id'   => $user->id,
            'old_values' => ['duty_status' => $oldStatus],
            'new_values' => ['duty_status' => $user->duty_status, 'notes' => $data['duty_notes'] ?? null],
        ]);

        return back()->with('success', "Updated duty status for {$user->name} to " . ucfirst(str_replace('_', ' ', $user->duty_status)) . ".");
    }

    /**
     * Resolve a job preset from a stored position title (exact, then soft match).
     */
    private function matchPresetForPosition(string $position): ?array
    {
        $needle = mb_strtolower(trim($position));
        if ($needle === '') {
            return null;
        }

        $allPresets = StaffPermission::allPresets(false);
        foreach ($allPresets as $preset) {
            if (mb_strtolower(trim((string) ($preset['position'] ?? ''))) === $needle) {
                return $preset;
            }
        }

        $first = explode(' ', $needle)[0] ?? '';
        if ($first === '') {
            return null;
        }

        foreach ($allPresets as $preset) {
            $title = mb_strtolower(trim((string) ($preset['position'] ?? '')));
            $name = mb_strtolower(trim((string) ($preset['name'] ?? '')));
            $titleFirst = explode(' ', $title)[0] ?? '';
            if (
                str_contains($needle, $titleFirst)
                || str_contains($title, $first)
                || str_contains($name, $first)
            ) {
                return $preset;
            }
        }

        return null;
    }

    /**
     * Keep only modules allowed by the matched job preset (same rules as Add staff).
     */
    private function filterModulesForPosition(string $position, mixed $modulesInput): array
    {
        $modulesInput = is_array($modulesInput) ? $modulesInput : [];
        $preset = $this->matchPresetForPosition($position);
        if ($preset === null) {
            return $modulesInput;
        }

        return array_intersect_key($modulesInput, array_flip(array_keys($preset['modules'] ?? [])));
    }

    /**
     * Saves the submitted modules for a staff member, keeping only known modules
     * and the actions each module allows. Returns the granted actions by module.
     */
    private function grantModules(User $user, mixed $modulesInput): array
    {
        $granted = [];
        foreach (is_array($modulesInput) ? $modulesInput : [] as $moduleKey => $moduleData) {
            $module = StaffPermission::MODULES[$moduleKey] ?? null;
            if (! $module || ! is_array($moduleData)) {
                continue;
            }

            $actions = $moduleData['actions'] ?? (isset($moduleData['enabled']) ? [] : $moduleData);
            $actions = array_values(array_unique(array_intersect(
                array_filter(is_array($actions) ? $actions : [], 'is_string'),
                $module['actions'] ?? []
            )));
            if (! $actions) {
                $actions = $module['default'] ?? [];
            }

            StaffPermission::create([
                'user_id' => $user->id,
                'module'  => $moduleKey,
                'actions' => $actions,
            ]);
            $granted[$moduleKey] = $actions;
        }

        return $granted;
    }
}
