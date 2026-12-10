<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ResortActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WebActivityController extends Controller
{
    public function index()
    {
        $activities = ResortActivity::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('activities.manage', [
            'activities' => $activities,
            'showing' => $activities->where('is_active', true)->count(),
            'bookable' => $activities->where('is_bookable', true)->where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request)
    {
        $activity = ResortActivity::create($this->validated($request) + $this->upload($request));
        AuditLog::log('activity_created', $activity, null, $activity->toArray());

        return redirect()->route('activities.manage')->with('success', $activity->title . ' added.');
    }

    public function update(Request $request, ResortActivity $activity)
    {
        $old = $activity->toArray();
        $activity->update($this->validated($request, $activity) + $this->upload($request, $activity));
        AuditLog::log('activity_updated', $activity, $old, $activity->fresh()->toArray());

        return redirect()->route('activities.manage')->with('success', $activity->title . ' updated.');
    }

    public function updateWithoutId(Request $request)
    {
        $id = $request->input('editing_id') ?: $request->input('id');
        if ($id && ($activity = ResortActivity::find($id))) {
            return $this->update($request, $activity);
        }

        return redirect()->route('activities.manage');
    }

    public function destroy(ResortActivity $activity)
    {
        $hasUpcoming = \App\Models\BookingActivity::query()
            ->where('resort_activity_id', $activity->id)
            ->whereHas('booking', function ($q) {
                $q->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
                    ->whereDate('check_out_date', '>=', now()->toDateString());
            })
            ->exists();
        if ($hasUpcoming) {
            return redirect()->route('activities.manage')
                ->with('error', "{$activity->title} cannot be deleted while it has active or upcoming bookings. Mark it unavailable instead.");
        }

        if ($activity->image_path) {
            Storage::disk('public')->delete($activity->image_path);
        }
        AuditLog::log('activity_removed', $activity, $activity->toArray(), null);
        $activity->delete();

        return redirect()->route('activities.manage')->with('success', 'Activity deleted.');
    }

    public function schedule(ResortActivity $activity)
    {
        $rows = \App\Models\BookingActivity::query()
            ->where('resort_activity_id', $activity->id)
            ->whereHas('booking', fn ($q) => $q->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES))
            ->with(['booking.user:id,name,email,phone'])
            ->get()
            ->sortBy(fn ($ba) => $ba->booking?->checkInDate()?->format('Y-m-d') ?? '9999-12-31')
            ->values();

        $bookings = $rows->map(function (\App\Models\BookingActivity $ba) {
            $b = $ba->booking;
            if (! $b) {
                return null;
            }
            $in = $b->checkInDate()->copy()->startOfDay();
            $out = $b->checkOutDate()->copy()->startOfDay();
            $isHourly = $b->isHourly();
            $isExclusive = $b->isSpecialResort();
            $kind = $isExclusive ? 'Exclusive' : ($isHourly ? 'Hourly' : 'Nightly');

            $dates = [$in->format('Y-m-d')];

            return [
                'id' => (int) $b->id,
                'reference_no' => (string) $b->reference_no,
                'guest_name' => (string) $b->guest_name,
                'guest_contact' => (string) ($b->guest_contact ?: ''),
                'kind' => $kind,
                'booking_type' => (string) $b->booking_type,
                'status' => (string) $b->status,
                'stage_label' => (string) $b->listStageLabel(),
                'check_in' => $in->format('Y-m-d'),
                'check_out' => $out->format('Y-m-d'),
                'check_in_display' => $in->format('m/d/Y'),
                'check_out_display' => $out->format('m/d/Y'),
                'nights' => (int) ($b->nights_count ?: 1),
                'hours' => $isHourly ? (int) ($b->hours_count ?: 1) : null,
                'time_slot' => (string) ($b->time_slot ?: ''),
                'guests_count' => max(1, (int) $ba->quantity),
                'total_amount' => number_format((float) $ba->price * max(1, (int) $ba->quantity), 2),
                'dates' => $dates,
            ];
        })->filter()->values();

        $unavailableBlock = null;
        if ($activity->hasScheduledUnavailability()) {
            $uFrom = $activity->unavailable_from->copy()->startOfDay();
            $uUntil = $activity->unavailableUntilDate();
            $uDates = [];
            for ($d = $uFrom->copy(); $d->lte($uUntil); $d->addDay()) {
                $uDates[] = $d->format('Y-m-d');
            }
            $unavailableBlock = [
                'status' => (string) $activity->status,
                'status_label' => $activity->status === ResortActivity::STATUS_UNDER_MAINTENANCE ? 'Under Maintenance' : 'Unavailable',
                'reason' => (string) ($activity->status_reason ?: ''),
                'from' => $uFrom->format('Y-m-d'),
                'until' => $uUntil->format('Y-m-d'),
                'from_display' => $uFrom->format('m/d/Y'),
                'until_display' => $uUntil->format('m/d/Y'),
                'dates' => $uDates,
            ];
        }

        return response()->json([
            'activity' => [
                'id' => (int) $activity->id,
                'title' => (string) $activity->title,
                'is_active' => (bool) $activity->is_active,
                'status' => (string) $activity->effectiveStatus(),
                'raw_status' => (string) ($activity->status ?: ResortActivity::STATUS_AVAILABLE),
                'status_label' => (string) $activity->statusLabel(),
                'status_reason' => (string) ($activity->status_reason ?: ''),
                'unavailable_from' => $activity->unavailable_from?->format('Y-m-d'),
                'unavailable_until' => $activity->unavailableUntilDate()?->format('Y-m-d'),
                'unavailable_label' => $activity->unavailableDateRangeLabel(),
                'has_bookings' => $activity->hasActiveOrUpcomingBookings(),
            ],
            'bookings' => $bookings,
            'unavailable_block' => $unavailableBlock,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function toggleAvailability(Request $request, ResortActivity $activity)
    {
        $targetStatus = $request->input('status');
        if (! in_array($targetStatus, ResortActivity::STATUSES, true)) {
            $targetStatus = $activity->is_active
                ? ResortActivity::STATUS_UNAVAILABLE
                : ResortActivity::STATUS_AVAILABLE;
        }
        $makingAvailable = $targetStatus === ResortActivity::STATUS_AVAILABLE;
        $reason = trim((string) $request->input('status_reason', ''));
        $mode = (string) $request->input('unavailable_mode', '');
        $fromRaw = trim((string) $request->input('unavailable_from', ''));
        $untilRaw = trim((string) $request->input('unavailable_until', ''));
        $isScheduled = ! $makingAvailable && ($mode === 'scheduled' || $fromRaw !== '');

        $unavailableFrom = null;
        $unavailableUntil = null;

        if (! $makingAvailable) {
            if ($request->has('status') && mb_strlen($reason) < 3) {
                return redirect()->route('activities.manage')
                    ->with('error', 'Please enter a reason (at least 3 characters) explaining why this activity is unavailable or under maintenance.');
            }

            if ($isScheduled) {
                if ($fromRaw === '') {
                    return redirect()->route('activities.manage')
                        ->with('error', 'Please choose a start date to schedule unavailability.');
                }
                try {
                    $fromDate = \Carbon\Carbon::parse($fromRaw)->startOfDay();
                    $untilDate = $untilRaw !== '' ? \Carbon\Carbon::parse($untilRaw)->startOfDay() : $fromDate->copy();
                } catch (\Throwable) {
                    return redirect()->route('activities.manage')
                        ->with('error', 'Please enter valid unavailability dates.');
                }
                if ($untilDate->lt($fromDate)) {
                    return redirect()->route('activities.manage')
                        ->with('error', 'The end date must be on or after the start date.');
                }

                $conflict = \App\Models\BookingActivity::query()
                    ->where('resort_activity_id', $activity->id)
                    ->whereHas('booking', function ($q) use ($fromDate, $untilDate) {
                        $q->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
                            ->whereDate('check_in_date', '>=', $fromDate->format('Y-m-d'))
                            ->whereDate('check_in_date', '<=', $untilDate->format('Y-m-d'));
                    })
                    ->with('booking')
                    ->first();

                if ($conflict && $conflict->booking) {
                    $b = $conflict->booking;
                    $targetLabel = $targetStatus === ResortActivity::STATUS_UNDER_MAINTENANCE ? 'under maintenance' : 'unavailable';

                    return redirect()->route('activities.manage')
                        ->with('error', "{$activity->title} cannot be scheduled {$targetLabel} on {$fromDate->format('m/d/Y')} – {$untilDate->format('m/d/Y')} because booking {$b->reference_no} ({$b->guest_name}) is booked on {$b->checkInDate()->format('m/d/Y')}.");
                }

                $unavailableFrom = $fromDate->format('Y-m-d');
                $unavailableUntil = $untilDate->format('Y-m-d');
            } else {
                if ($activity->hasActiveOrUpcomingBookings()) {
                    $targetLabel = $targetStatus === ResortActivity::STATUS_UNDER_MAINTENANCE ? 'under maintenance' : 'unavailable';

                    return redirect()->route('activities.manage')
                        ->with('error', "{$activity->title} cannot be marked {$targetLabel} indefinitely because it has active or upcoming bookings. Use \"Schedule / Reschedule for specific dates\" instead.");
                }
            }
        }

        $oldStatus = $activity->effectiveStatus();
        $activity->update([
            'is_active' => $makingAvailable ? true : $isScheduled,
            'is_bookable' => $makingAvailable ? true : $isScheduled,
            'status' => $targetStatus,
            'status_reason' => $makingAvailable ? null : ($reason !== '' ? mb_substr($reason, 0, 500) : 'Temporarily unavailable by management.'),
            'unavailable_from' => $makingAvailable ? null : $unavailableFrom,
            'unavailable_until' => $makingAvailable ? null : $unavailableUntil,
        ]);
        AuditLog::log('activity_status_updated', $activity, ['status' => $oldStatus], [
            'status' => $targetStatus,
            'reason' => $activity->status_reason,
            'unavailable_from' => $unavailableFrom,
            'unavailable_until' => $unavailableUntil,
        ]);

        $label = strtolower($activity->statusLabel());
        $rangeNote = $activity->unavailableDateRangeLabel() ? ' ('.$activity->unavailableDateRangeLabel().')' : '';

        return redirect()->route('activities.manage')
            ->with('success', "{$activity->title} is now {$label}{$rangeNote}.".(! $makingAvailable && $activity->status_reason ? " Reason: {$activity->status_reason}" : ''));
    }

    private function validated(Request $request, ?ResortActivity $activity = null): array
    {
        $request->merge([
            'title' => trim((string) $request->input('title')),
        ]);
        $data = $request->validate([
            'title' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($activity) {
                    $normalized = mb_strtolower(trim((string) $value));
                    $exists = ResortActivity::query()
                        ->whereRaw('LOWER(TRIM(title)) = ?', [$normalized])
                        ->when($activity, fn($q) => $q->whereKeyNot($activity->id))
                        ->exists();
                    if ($exists) {
                        $fail('This activity already exists. Duplicate entries are not allowed.');
                    }
                },
            ],
            'description' => 'required|string|min:10|max:2000',
            'schedule' => 'nullable|string|max:120',
            'duration' => 'nullable|string|max:80',
            'meeting_point' => 'nullable|string|max:160',
            'included' => 'nullable|string|max:500',
            'what_to_bring' => 'nullable|string|max:500',
            'price' => 'required|numeric|min:0|max:1000000',
            'max_guests' => 'nullable|integer|min:1|max:500',
            'daily_limit' => 'nullable|integer|min:1|max:5000',
            'icon' => 'nullable|string|max:40',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
        unset($data['image']);
        $data['icon'] = ($data['icon'] ?? '') !== '' ? $data['icon'] : 'bi-water';
        $data['price'] = $data['price'] ?? null;
        $data['max_guests'] = isset($data['max_guests']) ? (int) $data['max_guests'] : null;
        $data['daily_limit'] = isset($data['daily_limit']) ? (int) $data['daily_limit'] : null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? ($activity->sort_order ?? 0));
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_bookable'] = $request->has('is_bookable')
            ? $request->boolean('is_bookable')
            : $data['is_active'];

        return $data;
    }

    private function upload(Request $request, ?ResortActivity $activity = null): array
    {
        if ($request->hasFile('image')) {
            if ($activity?->image_path) {
                Storage::disk('public')->delete($activity->image_path);
            }

            return ['image_path' => $request->file('image')->store('activities', 'public')];
        }
        if ($request->boolean('remove_image') && $activity?->image_path) {
            Storage::disk('public')->delete($activity->image_path);

            return ['image_path' => null];
        }

        return [];
    }
}
