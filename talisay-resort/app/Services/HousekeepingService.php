<?php

namespace App\Services;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\HousekeepingInspection;
use App\Models\HousekeepingPhoto;
use App\Models\HousekeepingRequest;
use App\Models\HousekeepingTask;
use App\Models\HousekeepingTaskHistory;
use App\Models\NotificationModel;
use App\Models\ResortLocation;
use App\Models\User;
use App\Support\HousekeepingCatalog;
use App\Support\HousekeepingStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class HousekeepingService
{
    public function dashboardStats(?User $viewer = null): array
    {
        $units = AccommodationUnit::query();
        $tasks = HousekeepingTask::query();
        $requests = HousekeepingRequest::query();

        if ($viewer && $viewer->isStaff() && ! $viewer->isAdmin()) {
            $tasks->where('assigned_to', $viewer->id);
            $requests->where(function ($q) use ($viewer) {
                $q->whereNull('assigned_to')->orWhere('assigned_to', $viewer->id);
            });
        }

        $occupiedUnitIds = Booking::query()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->whereNotNull('accommodation_unit_id')
            ->pluck('accommodation_unit_id')
            ->unique()
            ->all();

        $openTaskUnitIds = HousekeepingTask::query()
            ->whereIn('status', ['pending', 'accepted', 'in_progress', 'inspection_required'])
            ->whereNotNull('accommodation_unit_id')
            ->pluck('accommodation_unit_id')
            ->unique()
            ->all();

        $blockedAvailableUnitIds = array_values(array_unique(array_merge($occupiedUnitIds, $openTaskUnitIds)));

        $readyToSellCount = (clone $units)
            ->available()
            ->whereNotIn('housekeeping_status', [
                HousekeepingStatus::DIRTY,
                HousekeepingStatus::REQUESTED,
                HousekeepingStatus::CLEANING,
                HousekeepingStatus::INSPECTION,
                HousekeepingStatus::MAINTENANCE,
            ])
            ->when($blockedAvailableUnitIds !== [], fn ($q) => $q->whereNotIn('id', $blockedAvailableUnitIds))
            ->count();

        return [
            'total_units' => (clone $units)->count(),
            'available_units' => $readyToSellCount,
            'occupied_units' => count($occupiedUnitIds),
            'needs_cleaning' => AccommodationUnit::whereIn('housekeeping_status', [
                HousekeepingStatus::DIRTY,
                HousekeepingStatus::REQUESTED,
                HousekeepingStatus::CLEANING,
                HousekeepingStatus::INSPECTION,
            ])->count(),
            'pending_requests' => (clone $requests)->where('status', 'pending')->count(),
            'in_progress_tasks' => (clone $tasks)->whereIn('status', ['accepted', 'in_progress'])->count(),
            'completed_tasks_today' => (clone $tasks)->whereDate('completed_at', today())
                ->whereIn('status', ['completed', 'inspection_required', 'approved'])->count(),
            'urgent_requests' => (clone $requests)->where('priority', 'urgent')->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'my_open_tasks' => $viewer
                ? HousekeepingTask::query()
                    ->when(! $viewer->isAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->where('assigned_to', $viewer->id)->orWhereNull('assigned_to')))
                    ->whereNotIn('status', ['completed', 'inspection_required', 'approved', 'rejected'])
                    ->count()
                : 0,
            'daily_activity' => HousekeepingTaskHistory::whereDate('created_at', today())->count(),
        ];
    }

    public function mapPayload(?string $search = null, ?string $status = null): array
    {
        $unitsQuery = AccommodationUnit::query()->orderBy('sort_order')->orderBy('unit_number');
        if ($search) {
            $unitsQuery->where(function ($q) use ($search) {
                $q->where('unit_number', 'like', "%{$search}%")
                    ->orWhere('variant', 'like', "%{$search}%")
                    ->orWhere('map_zone', 'like', "%{$search}%");
            });
        }
        if ($status) {
            $unitsQuery->where('housekeeping_status', $status);
        }

        $checkedIn = Booking::with('user')
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->whereNotNull('accommodation_unit_id')
            ->get()
            ->keyBy('accommodation_unit_id');

        $openRequests = HousekeepingRequest::with('guest')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latest()
            ->get()
            ->groupBy('accommodation_unit_id');

        $openTasks = HousekeepingTask::with('assignee')
            ->whereNotIn('status', ['approved', 'rejected'])
            ->latest()
            ->get()
            ->groupBy('accommodation_unit_id');

        $roomIndex = 0;
        $cottageIndex = 0;

        $units = $unitsQuery->get()->values()->map(function (AccommodationUnit $unit) use (
            $checkedIn,
            $openRequests,
            $openTasks,
            &$roomIndex,
            &$cottageIndex
        ) {
            $booking = $checkedIn->get($unit->id);
            $isCottage = $unit->unit_type === 'cottage';
            $typeIndex = $isCottage ? $cottageIndex++ : $roomIndex++;
            $coords = $this->resolveUnitCoords($unit, $typeIndex);

            $geo = $this->percentToLatLng((float) $coords['x'], (float) $coords['y']);

            return [
                'id' => $unit->id,
                'unit_number' => $unit->unit_number,
                'unit_type' => $unit->unit_type,
                'variant' => $unit->variant,
                'is_available' => (bool) $unit->is_available,
                'housekeeping_status' => $unit->housekeeping_status ?: HousekeepingStatus::CLEAN,
                'housekeeping_label' => HousekeepingStatus::label($unit->housekeeping_status ?: HousekeepingStatus::CLEAN),
                'color' => HousekeepingStatus::color($unit->housekeeping_status ?: HousekeepingStatus::CLEAN),
                'map_x' => $coords['x'],
                'map_y' => $coords['y'],
                'lat' => $geo['lat'],
                'lng' => $geo['lng'],
                'map_zone' => $unit->map_zone ?: ($isCottage ? 'Cottage Grove' : 'Room Wing'),
                'occupancy' => $booking ? [
                    'booking_id' => $booking->id,
                    'reference_no' => $booking->reference_no,
                    'guest_name' => $booking->user?->name,
                    'check_in' => optional($booking->check_in_date)->toDateString(),
                    'check_out' => optional($booking->check_out_date)->toDateString(),
                    'status' => $booking->status,
                ] : null,
                'pending_requests' => ($openRequests->get($unit->id) ?? collect())->map(fn ($r) => [
                    'id' => $r->id,
                    'reference_no' => $r->reference_no,
                    'service' => $r->serviceLabel(),
                    'priority' => $r->priority,
                    'status' => $r->status,
                    'notes' => $r->notes,
                ])->values(),
                'active_tasks' => ($openTasks->get($unit->id) ?? collect())->map(fn ($t) => [
                    'id' => $t->id,
                    'task_code' => $t->task_code,
                    'title' => $t->title,
                    'status' => $t->status,
                    'assignee' => $t->assignee?->name,
                    'priority' => $t->priority,
                ])->values(),
            ];
        });

        $facilities = ResortLocation::where('is_active', true)->orderBy('sort_order')->get()->map(function ($loc) {
            $geo = $this->percentToLatLng((float) $loc->map_x, (float) $loc->map_y);

            return [
                'id' => 'loc-'.$loc->id,
                'code' => $loc->code,
                'name' => $loc->name,
                'location_type' => $loc->location_type,
                'map_x' => $loc->map_x,
                'map_y' => $loc->map_y,
                'lat' => $geo['lat'],
                'lng' => $geo['lng'],
                'icon' => $loc->icon,
                'zone' => $loc->zone,
                'description' => $loc->description,
                'color' => 'facility',
            ];
        });

        return [
            'units' => $units,
            'facilities' => $facilities,
            'center' => ['lat' => 10.5807, 'lng' => 124.7656],
            'bounds' => [
                'north' => 10.5816,
                'south' => 10.5798,
                'west' => 124.7644,
                'east' => 124.7668,
            ],
            'place' => [
                'name' => 'Talisay Beach Resort',
                'address' => 'Purok 2, Barangay Maslug, Baybay City, Leyte',
            ],
            'legend' => HousekeepingStatus::LABELS,
            'colors' => HousekeepingStatus::COLORS,
        ];
    }

    public function createGuestRequest(User $guest, Booking $booking, array $data, array $photos = []): HousekeepingRequest
    {
        if ($guest->id !== (int) $booking->user_id) {
            throw new InvalidArgumentException('You can only request housekeeping for your own reservation.');
        }
        $isStayActive = in_array($booking->status, [Booking::STATUS_CHECKED_IN, 'check_in'], true)
            || ($booking->listStage() === 'check_in')
            || (in_array($booking->status, [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN], true)
                && optional($booking->checkInDate())->lte(now()->endOfDay())
                && ! $booking->stayHasEnded());

        if (! $isStayActive) {
            throw new InvalidArgumentException('Housekeeping requests are only available for checked-in guests during their stay.');
        }
        if (! $booking->accommodation_unit_id) {
            throw new InvalidArgumentException('This reservation has no assigned room or cottage.');
        }

        $service = $data['service_type'] ?? '';
        if (! array_key_exists($service, HousekeepingCatalog::SERVICES)) {
            throw new InvalidArgumentException('Choose a valid housekeeping service.');
        }

        return DB::transaction(function () use ($guest, $booking, $data, $photos, $service) {
            $paths = [];
            foreach ($photos as $file) {
                if ($file instanceof UploadedFile) {
                    $paths[] = $file->store('housekeeping/requests', 'public');
                }
            }

            $request = HousekeepingRequest::create([
                'reference_no' => $this->nextReference('HKR'),
                'booking_id' => $booking->id,
                'user_id' => $guest->id,
                'accommodation_unit_id' => $booking->accommodation_unit_id,
                'service_type' => $service,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'photo_paths' => $paths ?: null,
            ]);

            foreach ($paths as $path) {
                HousekeepingPhoto::create([
                    'housekeeping_request_id' => $request->id,
                    'uploaded_by' => $guest->id,
                    'kind' => 'request',
                    'path' => $path,
                ]);
            }

            $unit = AccommodationUnit::find($booking->accommodation_unit_id);
            if ($unit && ! in_array($unit->housekeeping_status, [HousekeepingStatus::CLEANING, HousekeepingStatus::INSPECTION], true)) {
                $unit->update(['housekeeping_status' => HousekeepingStatus::REQUESTED]);
            }

            $this->notifyHousekeepingStaff(
                'New Housekeeping Request',
                sprintf(
                    'Room: %s | Guest: %s | Request: %s%s',
                    $unit?->unit_number ?? 'N/A',
                    $guest->name,
                    HousekeepingCatalog::serviceLabel($service),
                    ! empty($data['notes']) ? ' | '.$data['notes'] : ''
                ),
                [
                    'type' => 'housekeeping',
                    'request_id' => $request->id,
                    'booking_id' => $booking->id,
                    'reference_no' => $booking->reference_no,
                    'unit_id' => $unit?->id,
                    'priority' => $request->priority,
                ]
            );

            return $request->fresh(['unit', 'booking', 'guest']);
        });
    }

    public function updateRequestStatus(HousekeepingRequest $request, string $status, User $actor): HousekeepingRequest
    {
        if (! array_key_exists($status, HousekeepingCatalog::REQUEST_STATUSES)) {
            throw new InvalidArgumentException('Choose a valid request status.');
        }

        return DB::transaction(function () use ($request, $status, $actor) {
            $from = $request->status;
            $attrs = ['status' => $status];

            if (in_array($status, ['assigned', 'in_progress', 'completed'], true) && ! $request->assigned_to) {
                $attrs['assigned_to'] = $actor->id;
            }
            if ($status === 'in_progress' && ! $request->started_at) {
                $attrs['started_at'] = now();
            }
            if ($status === 'completed') {
                $attrs['completed_at'] = now();
            }

            $request->update($attrs);

            $unit = AccommodationUnit::find($request->accommodation_unit_id);
            if ($unit) {
                if ($status === 'in_progress') {
                    $unit->update(['housekeeping_status' => HousekeepingStatus::CLEANING]);
                } elseif (in_array($status, ['pending', 'assigned'], true) && ! in_array($unit->housekeeping_status, [HousekeepingStatus::CLEANING, HousekeepingStatus::INSPECTION], true)) {
                    $unit->update(['housekeeping_status' => HousekeepingStatus::REQUESTED]);
                } elseif (in_array($status, ['completed', 'cancelled'], true)) {
                    $hasOtherOpen = HousekeepingRequest::where('accommodation_unit_id', $unit->id)
                        ->where('id', '!=', $request->id)
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->exists();
                    if (! $hasOtherOpen) {
                        $occupied = Booking::where('accommodation_unit_id', $unit->id)
                            ->whereIn('status', [Booking::STATUS_CHECKED_IN, Booking::STATUS_PAID])
                            ->get()
                            ->contains(fn (Booking $b) => $b->status === Booking::STATUS_CHECKED_IN || $b->listStage() === 'check_in');
                        $unit->update([
                            'housekeeping_status' => $occupied ? HousekeepingStatus::OCCUPIED : HousekeepingStatus::CLEAN,
                        ]);
                    }
                }
            }

            if ($from !== $status && $request->user_id) {
                $label = HousekeepingCatalog::REQUEST_STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status));
                NotificationModel::notifyUser(
                    $request->user_id,
                    'system',
                    'Housekeeping Request Update',
                    'Your housekeeping request '.$request->reference_no.' is now '.$label.'.',
                    ['type' => 'housekeeping', 'request_id' => $request->id, 'booking_id' => $request->booking_id]
                );
            }

            return $request->fresh(['guest', 'unit', 'booking', 'assignee']);
        });
    }

    public function createManualTask(User $actor, array $data): HousekeepingTask
    {
        $unitId = (int) ($data['accommodation_unit_id'] ?? 0);
        $unit = AccommodationUnit::findOrFail($unitId);

        $assignedTo = ! empty($data['assigned_to'])
            ? (int) $data['assigned_to']
            : $this->recommendedStaff()?->id;

        return DB::transaction(function () use ($actor, $data, $unit, $assignedTo) {
            $task = HousekeepingTask::create([
                'task_code' => $this->nextReference('HKT'),
                'housekeeping_request_id' => $data['housekeeping_request_id'] ?? null,
                'booking_id' => $data['booking_id'] ?? null,
                'accommodation_unit_id' => $unit->id,
                'assigned_to' => $assignedTo,
                'assigned_by' => $actor->id,
                'category' => $data['category'] ?? 'general_cleaning',
                'title' => $data['title'] ?? ('Clean '.$unit->unit_number),
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'pending',
                'due_at' => $data['due_at'] ?? null,
                'requires_inspection' => array_key_exists('requires_inspection', $data)
                    ? (bool) $data['requires_inspection']
                    : true,
            ]);

            $this->recordHistory($task, $actor, null, 'pending', 'created', $data['description'] ?? null);

            if (! empty($data['housekeeping_request_id'])) {
                HousekeepingRequest::whereKey($data['housekeeping_request_id'])->update([
                    'status' => 'assigned',
                    'assigned_to' => $assignedTo,
                    'acknowledged_at' => now(),
                ]);
            }

            if ($unit->housekeeping_status === HousekeepingStatus::CLEAN) {
                $unit->update(['housekeeping_status' => HousekeepingStatus::REQUESTED]);
            }

            if (! empty($assignedTo)) {
                $this->notifyAssignee($task);
            }

            return $task->fresh(['unit', 'assignee', 'request']);
        });
    }

    public function assignTask(HousekeepingTask $task, User $staff, User $actor): HousekeepingTask
    {
        $from = $task->status;
        $task->update([
            'assigned_to' => $staff->id,
            'assigned_by' => $actor->id,
            'status' => $task->status === 'reassigned' ? 'pending' : $task->status,
        ]);
        if ($task->housekeeping_request_id) {
            HousekeepingRequest::whereKey($task->housekeeping_request_id)->update(['assigned_to' => $staff->id, 'status' => 'assigned']);
        }
        $this->recordHistory($task, $actor, $from, $task->status, 'assigned', 'Assigned to '.$staff->name);
        $this->notifyAssignee($task->fresh());

        return $task->fresh(['assignee', 'unit']);
    }

    public function updateTaskStatus(HousekeepingTask $task, string $status, User $actor, ?string $notes = null, array $photos = []): HousekeepingTask
    {
        $allowed = [
            'pending' => ['accepted', 'reassigned', 'rejected'],
            'accepted' => ['in_progress', 'reassigned', 'rejected'],
            'in_progress' => ['completed', 'inspection_required', 'reassigned'],
            'completed' => ['inspection_required', 'approved'],
            'inspection_required' => ['approved', 'rejected'],
            'rejected' => ['pending', 'reassigned'],
            'reassigned' => ['pending', 'accepted'],
            'approved' => [],
        ];

        $from = $task->status;
        if ($from === $status) {
            return $task;
        }
        if (! in_array($status, $allowed[$from] ?? [], true) && ! $actor->isAdmin()) {
            // Staff workflow shortcuts
            $staffFlow = [
                'pending' => ['accepted', 'in_progress'],
                'accepted' => ['in_progress', 'completed'],
                'in_progress' => ['completed'],
            ];
            if (! in_array($status, $staffFlow[$from] ?? [], true)) {
                throw new InvalidArgumentException("Cannot change task from {$from} to {$status}.");
            }
        }

        return DB::transaction(function () use ($task, $status, $actor, $notes, $photos, $from) {
            $attrs = ['status' => $status];
            if (! $task->assigned_to && in_array($status, ['accepted', 'in_progress', 'completed'], true)) {
                $attrs['assigned_to'] = $actor->id;
            }
            if ($status === 'accepted') {
                $attrs['accepted_at'] = now();
            }
            if ($status === 'in_progress') {
                $attrs['started_at'] = $task->started_at ?? now();
            }
            if ($status === 'completed') {
                $attrs['completed_at'] = now();
                if ($task->requires_inspection) {
                    $attrs['status'] = 'inspection_required';
                    $status = 'inspection_required';
                }
            }

            $task->update($attrs);
            $this->recordHistory($task, $actor, $from, $status, 'status_changed', $notes);

            foreach ($photos as $kind => $files) {
                foreach ((array) $files as $file) {
                    if ($file instanceof UploadedFile) {
                        HousekeepingPhoto::create([
                            'housekeeping_task_id' => $task->id,
                            'uploaded_by' => $actor->id,
                            'kind' => is_string($kind) ? $kind : 'after',
                            'path' => $file->store('housekeeping/tasks', 'public'),
                        ]);
                    }
                }
            }

            $this->syncUnitStatusFromTask($task->fresh());

            if ($task->housekeeping_request_id) {
                $reqStatus = match ($status) {
                    'in_progress', 'accepted' => 'in_progress',
                    'completed', 'inspection_required', 'approved' => 'completed',
                    'rejected' => 'pending',
                    default => null,
                };
                if ($reqStatus) {
                    $reqUpdate = ['status' => $reqStatus];
                    if ($reqStatus === 'completed') {
                        $reqUpdate['completed_at'] = now();
                    }
                    if ($reqStatus === 'in_progress') {
                        $reqUpdate['started_at'] = now();
                    }
                    HousekeepingRequest::whereKey($task->housekeeping_request_id)->update($reqUpdate);
                }

                if (in_array($status, ['completed', 'inspection_required', 'approved'], true)) {
                    $request = HousekeepingRequest::find($task->housekeeping_request_id);
                    if ($request) {
                        NotificationModel::notifyUser(
                            $request->user_id,
                            'system',
                            'Housekeeping Request Update',
                            'Your housekeeping request '.$request->reference_no.' is now '.$status.'.',
                            ['type' => 'housekeeping', 'request_id' => $request->id, 'booking_id' => $request->booking_id]
                        );
                    }
                }
            }

            return $task->fresh(['unit', 'assignee', 'photos', 'history']);
        });
    }

    public function inspect(HousekeepingTask $task, User $inspector, string $result, ?string $notes = null): HousekeepingTask
    {
        if (! in_array($result, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Inspection result must be approved or rejected.');
        }

        return DB::transaction(function () use ($task, $inspector, $result, $notes) {
            HousekeepingInspection::create([
                'housekeeping_task_id' => $task->id,
                'inspector_id' => $inspector->id,
                'result' => $result,
                'notes' => $notes,
                'inspected_at' => now(),
            ]);

            $from = $task->status;
            $task->update(['status' => $result === 'approved' ? 'approved' : 'rejected']);
            $this->recordHistory($task, $inspector, $from, $task->status, 'inspection_'.$result, $notes);
            $this->syncUnitStatusFromTask($task->fresh());

            if ($task->assigned_to) {
                NotificationModel::notifyUser(
                    $task->assigned_to,
                    'system',
                    'Inspection '.$result,
                    'Task '.$task->task_code.' was '.$result.'.',
                    ['type' => 'housekeeping', 'task_id' => $task->id, 'unit_id' => $task->accommodation_unit_id]
                );
            }

            return $task->fresh(['inspections', 'unit']);
        });
    }

    public function onBookingStatusChanged(Booking $booking, string $oldStatus, string $newStatus): void
    {
        if (! $booking->accommodation_unit_id) {
            return;
        }

        $unit = AccommodationUnit::find($booking->accommodation_unit_id);
        if (! $unit) {
            return;
        }

        if ($newStatus === Booking::STATUS_CHECKED_IN) {
            $unit->update(['housekeeping_status' => HousekeepingStatus::OCCUPIED]);

            return;
        }

        if ($newStatus === Booking::STATUS_CHECKED_OUT) {
            $unit->update(['housekeeping_status' => HousekeepingStatus::DIRTY]);
            $actor = User::query()->where('role', 'admin')->where('is_active', true)->first()
                ?? auth()->user();
            if ($actor) {
                $this->createManualTask($actor, [
                    'accommodation_unit_id' => $unit->id,
                    'booking_id' => $booking->id,
                    'category' => 'general_cleaning',
                    'title' => 'Post check-out cleaning — '.$unit->unit_number,
                    'description' => 'Automatic task after guest checked out ('.$booking->reference_no.').',
                    'priority' => 'high',
                    'requires_inspection' => true,
                ]);
            }
        }
    }

    public function seedDefaultFacilities(): void
    {
        $defaults = [
            ['code' => 'reception', 'name' => 'Reception Area', 'location_type' => 'facility', 'zone' => 'Front', 'map_x' => 50, 'map_y' => 90, 'icon' => 'bi-door-open'],
            ['code' => 'pool', 'name' => 'Swimming Pool', 'location_type' => 'facility', 'zone' => 'Central', 'map_x' => 52, 'map_y' => 48, 'icon' => 'bi-water'],
            ['code' => 'restaurant', 'name' => 'Restaurant', 'location_type' => 'facility', 'zone' => 'Central', 'map_x' => 78, 'map_y' => 58, 'icon' => 'bi-cup-hot'],
            ['code' => 'function_hall', 'name' => 'Function Hall', 'location_type' => 'facility', 'zone' => 'Events', 'map_x' => 14, 'map_y' => 48, 'icon' => 'bi-building'],
            ['code' => 'restrooms', 'name' => 'Restrooms', 'location_type' => 'amenity', 'zone' => 'Central', 'map_x' => 38, 'map_y' => 58, 'icon' => 'bi-badge-wc'],
            ['code' => 'villa_lane', 'name' => 'Villa Lane', 'location_type' => 'facility', 'zone' => 'Premium', 'map_x' => 90, 'map_y' => 12, 'icon' => 'bi-house-heart'],
        ];

        foreach ($defaults as $i => $row) {
            ResortLocation::updateOrCreate(
                ['code' => $row['code']],
                $row + ['is_active' => true, 'sort_order' => $i + 1]
            );
        }
    }

    public function housekeepingStaff(): \Illuminate\Support\Collection
    {
        return User::query()
            ->where('role', 'staff')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('permissions', fn ($p) => $p->where('module', 'housekeeping'))
                    ->orWhere('position', 'like', '%housekeep%')
                    ->orWhere('department', 'like', '%housekeep%');
            })
            ->orderBy('name')
            ->get();
    }

    /** Pick the active housekeeping staff member with the fewest open tasks. */
    public function recommendedStaff(): ?User
    {
        $staff = $this->housekeepingStaff();
        if ($staff->isEmpty()) {
            return null;
        }

        $loads = HousekeepingTask::query()
            ->selectRaw('assigned_to, count(*) as open_count')
            ->whereIn('assigned_to', $staff->pluck('id'))
            ->whereNotIn('status', ['approved', 'rejected'])
            ->groupBy('assigned_to')
            ->pluck('open_count', 'assigned_to');

        return $staff
            ->sortBy(fn (User $u) => [(int) ($loads[$u->id] ?? 0), strtolower($u->name)])
            ->first();
    }

    private function syncUnitStatusFromTask(HousekeepingTask $task): void
    {
        $unit = $task->unit;
        if (! $unit) {
            return;
        }

        $occupied = Booking::where('accommodation_unit_id', $unit->id)
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->exists();

        $status = match ($task->status) {
            'accepted', 'in_progress' => HousekeepingStatus::CLEANING,
            'inspection_required' => HousekeepingStatus::INSPECTION,
            'approved' => $occupied ? HousekeepingStatus::OCCUPIED : HousekeepingStatus::CLEAN,
            'rejected', 'reassigned', 'pending' => $occupied ? HousekeepingStatus::OCCUPIED : HousekeepingStatus::DIRTY,
            'completed' => $task->requires_inspection
                ? HousekeepingStatus::INSPECTION
                : ($occupied ? HousekeepingStatus::OCCUPIED : HousekeepingStatus::CLEAN),
            default => $unit->housekeeping_status,
        };

        $unit->update(['housekeeping_status' => $status]);
    }

    /**
     * Map % positions onto the Maslug beachfront footprint used by the virtual tour /
     * Google Maps area around Talisay Beach Resort (sea west, road east).
     */
    private function percentToLatLng(float $x, float $y): array
    {
        $north = 10.5816;
        $south = 10.5798;
        $west = 124.7644;
        $east = 124.7668;
        $x = max(0, min(100, $x));
        $y = max(0, min(100, $y));

        return [
            'lat' => round($north - (($y / 100) * ($north - $south)), 6),
            'lng' => round($west + (($x / 100) * ($east - $west)), 6),
        ];
    }

    private function resolveUnitCoords(AccommodationUnit $unit, int $index): array
    {
        if ($unit->map_x !== null && $unit->map_y !== null) {
            return ['x' => (int) $unit->map_x, 'y' => (int) $unit->map_y];
        }

        // Beach-resort layout: cottages nearer the shore (west), rooms inland (east/south).
        $isCottage = $unit->unit_type === 'cottage';

        if ($isCottage) {
            $cols = 4;
            $col = $index % $cols;
            $row = intdiv($index, $cols);

            return [
                'x' => 12 + ($col * 14),
                'y' => 14 + ($row * 12),
            ];
        }

        $cols = 5;
        $col = $index % $cols;
        $row = intdiv($index, $cols);

        return [
            'x' => 28 + ($col * 12),
            'y' => 70 + ($row * 9),
        ];
    }

    private function nextReference(string $prefix): string
    {
        return $prefix.'-'.strtoupper(Str::random(8));
    }

    private function recordHistory(HousekeepingTask $task, ?User $actor, ?string $from, string $to, string $event, ?string $notes = null): void
    {
        HousekeepingTaskHistory::create([
            'housekeeping_task_id' => $task->id,
            'actor_id' => $actor?->id,
            'from_status' => $from,
            'to_status' => $to,
            'event' => $event,
            'notes' => $notes,
        ]);
    }

    private function notifyAssignee(HousekeepingTask $task): void
    {
        if (! $task->assigned_to) {
            return;
        }

        NotificationModel::notifyUser(
            $task->assigned_to,
            'system',
            'Housekeeping Task Assigned',
            sprintf('%s — %s (%s)', $task->task_code, $task->title, $task->unit?->unit_number),
            [
                'type' => 'housekeeping',
                'task_id' => $task->id,
                'unit_id' => $task->accommodation_unit_id,
                'priority' => $task->priority,
            ]
        );
    }

    private function notifyHousekeepingStaff(string $title, string $message, array $data): void
    {
        $staffIds = $this->housekeepingStaff()->pluck('id')->all();
        $adminIds = User::where('role', 'admin')->where('is_active', true)->pluck('id')->all();
        foreach (array_unique(array_merge($staffIds, $adminIds)) as $userId) {
            NotificationModel::notifyUser($userId, 'system', $title, $message, $data);
        }
    }
}
