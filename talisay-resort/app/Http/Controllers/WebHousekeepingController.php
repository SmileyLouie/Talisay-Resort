<?php

namespace App\Http\Controllers;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\HousekeepingRequest;
use App\Models\HousekeepingTask;
use App\Models\HousekeepingTaskHistory;
use App\Models\User;
use App\Services\HousekeepingService;
use App\Support\HousekeepingCatalog;
use Illuminate\Http\Request;

class WebHousekeepingController extends Controller
{
    public function __construct(private HousekeepingService $housekeeping)
    {
    }

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'dashboard');
        $viewer = $request->user();
        $stats = $this->housekeeping->dashboardStats($viewer);
        $map = $this->housekeeping->mapPayload($request->query('q'), $request->query('status'));
        $staff = $this->housekeeping->housekeepingStaff();

        $requestsQuery = HousekeepingRequest::with(['guest', 'unit', 'booking', 'assignee'])->latest();
        $tasksQuery = HousekeepingTask::with(['unit', 'assignee', 'request', 'booking'])->latest();

        if ($viewer->isStaff() && ! $viewer->isAdmin()) {
            $tasksQuery->where(function ($q) use ($viewer) {
                $q->where('assigned_to', $viewer->id)->orWhereNull('assigned_to');
            });
        }

        if ($request->filled('request_status')) {
            $requestsQuery->where('status', $request->query('request_status'));
        }
        if ($request->filled('task_status')) {
            $tasksQuery->where('status', $request->query('task_status'));
        }
        if ($request->filled('unit')) {
            $unitId = $request->integer('unit');
            $tasksQuery->where('accommodation_unit_id', $unitId);
            $requestsQuery->where('accommodation_unit_id', $unitId);
        }

        $openTasksQuery = (clone $tasksQuery)->whereNotIn('status', ['approved', 'completed', 'rejected']);
        $openTasks = $openTasksQuery->limit(12)->get();

        $requests = $requestsQuery->paginate(12, ['*'], 'requests_page')->withQueryString();
        $tasks = $tasksQuery->paginate(12, ['*'], 'tasks_page')->withQueryString();
        $history = HousekeepingTaskHistory::with(['task.unit', 'actor'])->latest()->limit(20)->get();
        $units = AccommodationUnit::orderBy('unit_number')->get(['id', 'unit_number', 'unit_type']);
        $checkedInBookings = Booking::with('user', 'accommodationUnit')
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->latest()
            ->limit(50)
            ->get();

        $report = null;
        if ($tab === 'reports' && ($viewer->isAdmin() || $viewer->hasPermission('housekeeping', 'view_reports'))) {
            $from = $request->query('from', now()->subDays(7)->toDateString());
            $to = $request->query('to', now()->toDateString());
            $report = [
                'from' => $from,
                'to' => $to,
                'completed' => HousekeepingTask::whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])->count(),
                'pending_requests' => HousekeepingRequest::where('status', 'pending')->count(),
                'rejected' => HousekeepingTask::where('status', 'rejected')->whereBetween('updated_at', [$from.' 00:00:00', $to.' 23:59:59'])->count(),
                'by_staff' => HousekeepingTask::selectRaw('assigned_to, count(*) as total')
                    ->whereNotNull('assigned_to')
                    ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
                    ->groupBy('assigned_to')
                    ->with('assignee')
                    ->get(),
                'avg_minutes' => (int) round(
                    HousekeepingTask::whereNotNull('completed_at')
                        ->whereNotNull('started_at')
                        ->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
                        ->get()
                        ->avg(fn ($t) => $t->started_at->diffInMinutes($t->completed_at)) ?? 0
                ),
            ];
        }

        return view('housekeeping.index', [
            'tab' => $tab,
            'stats' => $stats,
            'map' => $map,
            'requests' => $requests,
            'tasks' => $tasks,
            'openTasks' => $openTasks,
            'history' => $history,
            'staff' => $staff,
            'units' => $units,
            'checkedInBookings' => $checkedInBookings,
            'services' => HousekeepingCatalog::SERVICES,
            'priorities' => HousekeepingCatalog::PRIORITIES,
            'taskStatuses' => HousekeepingCatalog::TASK_STATUSES,
            'requestStatuses' => HousekeepingCatalog::REQUEST_STATUSES,
            'report' => $report,
            'focusTask' => $request->integer('task') ?: null,
            'focusRequest' => $request->integer('request') ?: null,
            'focusUnit' => $request->integer('unit') ?: null,
        ]);
    }

    public function assignBoard(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $requests = HousekeepingRequest::with(['guest', 'unit', 'booking', 'assignee'])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latest()
            ->paginate(12, ['*'], 'requests_page')
            ->withQueryString();

        $tasks = HousekeepingTask::with(['unit', 'assignee', 'request', 'booking'])
            ->whereNotIn('status', ['approved', 'rejected'])
            ->latest()
            ->paginate(12, ['*'], 'tasks_page')
            ->withQueryString();

        $units = AccommodationUnit::orderBy('unit_number')
            ->get(['id', 'unit_number', 'unit_type', 'housekeeping_status']);
        $staff = $this->housekeeping->housekeepingStaff();
        $recommendedStaff = $this->housekeeping->recommendedStaff();

        $openRequests = HousekeepingRequest::with(['unit', 'guest'])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latest()
            ->get();

        $pendingByUnit = [];
        foreach ($openRequests as $req) {
            if ($req->accommodation_unit_id && ! isset($pendingByUnit[$req->accommodation_unit_id])) {
                $pendingByUnit[$req->accommodation_unit_id] = [
                    'request_id' => $req->id,
                    'booking_id' => $req->booking_id,
                    'service_type' => $req->service_type,
                    'service_label' => $req->serviceLabel(),
                    'priority' => $req->priority ?: 'normal',
                    'notes' => $req->notes ?? '',
                    'unit_number' => $req->unit?->unit_number ?? '',
                ];
            }
        }

        $focusUnit = $request->integer('unit') ?: null;
        $recommendedUnitId = $focusUnit
            ?? $openRequests->first()?->accommodation_unit_id
            ?? $units->first(fn ($u) => in_array($u->housekeeping_status, ['requested', 'dirty'], true))?->id
            ?? $units->first()?->id;

        $checkedInBookings = Booking::with('user', 'accommodationUnit')
            ->whereIn('status', [Booking::STATUS_CHECKED_IN, Booking::STATUS_PAID])
            ->whereNotNull('accommodation_unit_id')
            ->latest()
            ->limit(50)
            ->get()
            ->filter(fn (Booking $b) => $b->status === Booking::STATUS_CHECKED_IN || $b->listStage() === 'check_in')
            ->values();

        return view('housekeeping.assign', [
            'requests' => $requests,
            'tasks' => $tasks,
            'staff' => $staff,
            'recommendedStaff' => $recommendedStaff,
            'units' => $units,
            'recommendedUnitId' => $recommendedUnitId,
            'pendingByUnit' => $pendingByUnit,
            'checkedInBookings' => $checkedInBookings,
            'services' => HousekeepingCatalog::SERVICES,
            'priorities' => HousekeepingCatalog::PRIORITIES,
            'stats' => $this->housekeeping->dashboardStats($request->user()),
            'focusTask' => $request->integer('task') ?: null,
            'focusRequest' => $request->integer('request') ?: null,
            'focusUnit' => $focusUnit,
        ]);
    }

    public function storeRequest(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'booking_id' => ['required', 'exists:bookings,id'],
            'service_type' => ['required', 'string'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $booking = Booking::findOrFail($data['booking_id']);
        $this->housekeeping->createGuestRequest(
            $booking->user,
            $booking,
            $data,
            $request->file('photos', [])
        );

        return back()->with('success', 'Housekeeping request submitted.');
    }

    public function updateRequestStatus(Request $request, HousekeepingRequest $housekeepingRequest)
    {
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasPermission('housekeeping', 'view'),
            403
        );

        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(HousekeepingCatalog::REQUEST_STATUSES))],
        ]);

        $this->housekeeping->updateRequestStatus($housekeepingRequest, $data['status'], $request->user());

        return back()->with(
            'success',
            'Request '.$housekeepingRequest->reference_no.' updated to '.(HousekeepingCatalog::REQUEST_STATUSES[$data['status']] ?? $data['status']).'.'
        );
    }

    public function storeTask(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'accommodation_unit_id' => ['required', 'exists:accommodation_units,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'housekeeping_request_id' => ['nullable', 'exists:housekeeping_requests,id'],
            'booking_id' => ['nullable', 'exists:bookings,id'],
            'category' => ['required', 'string'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['required', 'in:low,normal,high,urgent'],
            'due_at' => ['nullable', 'date'],
            'requires_inspection' => ['nullable', 'boolean'],
        ]);

        $data['requires_inspection'] = $request->boolean('requires_inspection', true);
        $this->housekeeping->createManualTask($request->user(), $data);

        return redirect()->route('maintenance.housekeeping')
            ->with('success', 'Housekeeping task created.');
    }

    public function assign(Request $request, HousekeepingTask $task)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'assigned_to' => ['required', 'exists:users,id'],
        ]);

        $staff = User::findOrFail($data['assigned_to']);
        $this->housekeeping->assignTask($task, $staff, $request->user());

        return back()->with('success', 'Task assigned to '.$staff->name.'.');
    }

    public function updateStatus(Request $request, HousekeepingTask $task)
    {
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasPermission('housekeeping', 'manage_tasks')
            || (int) $task->assigned_to === (int) $request->user()->id,
            403
        );

        $data = $request->validate([
            'status' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'before_photos.*' => ['nullable', 'image', 'max:5120'],
            'after_photos.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $this->housekeeping->updateTaskStatus(
            $task,
            $data['status'],
            $request->user(),
            $data['notes'] ?? null,
            [
                'before' => $request->file('before_photos', []),
                'after' => $request->file('after_photos', []),
            ]
        );

        return back()->with('success', 'Task status updated.');
    }

    public function inspect(Request $request, HousekeepingTask $task)
    {
        abort_unless($request->user()->isAdmin() || $request->user()->hasPermission('housekeeping', 'inspect'), 403);

        $data = $request->validate([
            'result' => ['required', 'in:approved,rejected'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->housekeeping->inspect($task, $request->user(), $data['result'], $data['notes'] ?? null);

        return back()->with('success', 'Inspection recorded.');
    }

    public function mapJson(Request $request)
    {
        return response()->json($this->housekeeping->mapPayload(
            $request->query('q'),
            $request->query('status')
        ));
    }
}
