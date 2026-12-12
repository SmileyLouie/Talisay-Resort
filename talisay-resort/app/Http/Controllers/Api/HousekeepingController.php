<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\HousekeepingRequest;
use App\Models\HousekeepingTask;
use App\Services\HousekeepingService;
use App\Support\HousekeepingCatalog;
use Illuminate\Http\Request;

class HousekeepingController extends Controller
{
    public function __construct(private HousekeepingService $housekeeping)
    {
    }

    /** Tourist: services catalog */
    public function catalog()
    {
        return response()->json([
            'services' => collect(HousekeepingCatalog::SERVICES)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
            ])->values(),
            'priorities' => HousekeepingCatalog::PRIORITIES,
        ]);
    }

    /** Tourist: list own requests */
    public function myRequests(Request $request)
    {
        $rows = HousekeepingRequest::with(['unit', 'booking'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(20);

        return response()->json($rows);
    }

    /** Tourist: create request for checked-in booking */
    public function storeGuestRequest(Request $request)
    {
        $data = $request->validate([
            'booking_id' => ['required', 'exists:bookings,id'],
            'service_type' => ['required', 'string'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $booking = Booking::findOrFail($data['booking_id']);

        try {
            $row = $this->housekeeping->createGuestRequest(
                $request->user(),
                $booking,
                $data,
                $request->file('photos', [])
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $row], 201);
    }

    /** Staff mobile: dashboard */
    public function staffDashboard(Request $request)
    {
        $this->assertHousekeepingAccess($request);

        return response()->json([
            'stats' => $this->housekeeping->dashboardStats($request->user()),
            'map' => $this->housekeeping->mapPayload(),
        ]);
    }

    /** Staff mobile: tasks */
    public function staffTasks(Request $request)
    {
        $this->assertHousekeepingAccess($request);
        $query = HousekeepingTask::with(['unit', 'request', 'assignee'])->latest();

        if (! $request->user()->isAdmin()) {
            $query->where(function ($q) use ($request) {
                $q->where('assigned_to', $request->user()->id)->orWhereNull('assigned_to');
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return response()->json($query->paginate(30));
    }

    public function updateStaffTask(Request $request, HousekeepingTask $task)
    {
        $this->assertHousekeepingAccess($request);
        abort_unless(
            $request->user()->isAdmin()
            || $task->assigned_to === null
            || (int) $task->assigned_to === (int) $request->user()->id
            || $request->user()->hasPermission('housekeeping', 'manage_tasks'),
            403
        );

        $data = $request->validate([
            'status' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'after_photos.*' => ['nullable', 'image', 'max:5120'],
            'before_photos.*' => ['nullable', 'image', 'max:5120'],
        ]);

        try {
            $task = $this->housekeeping->updateTaskStatus(
                $task,
                $data['status'],
                $request->user(),
                $data['notes'] ?? null,
                [
                    'before' => $request->file('before_photos', []),
                    'after' => $request->file('after_photos', []),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $task]);
    }

    public function staffMap(Request $request)
    {
        $this->assertHousekeepingAccess($request);

        return response()->json($this->housekeeping->mapPayload(
            $request->query('q'),
            $request->query('status')
        ));
    }

    public function staffRequests(Request $request)
    {
        $this->assertHousekeepingAccess($request);

        return response()->json(
            HousekeepingRequest::with(['guest', 'unit', 'booking'])
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->latest()
                ->paginate(30)
        );
    }

    public function updateStaffRequestStatus(Request $request, HousekeepingRequest $housekeepingRequest)
    {
        $this->assertHousekeepingAccess($request);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(HousekeepingCatalog::REQUEST_STATUSES))],
        ]);

        try {
            $updated = $this->housekeeping->updateRequestStatus($housekeepingRequest, $data['status'], $request->user());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    private function assertHousekeepingAccess(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->isAdmin() || $user->hasPermission('housekeeping', 'view')),
            403,
            'Housekeeping access required.'
        );
    }
}
