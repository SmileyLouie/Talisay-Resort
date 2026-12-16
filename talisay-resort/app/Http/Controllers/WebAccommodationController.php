<?php

namespace App\Http\Controllers;

use App\Models\AccommodationUnit;
use App\Models\AmenityItem;
use App\Models\AuditLog;
use App\Models\UnitVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WebAccommodationController extends WebControllers
{
    // ─── Admin/Staff: Rooms and cottages are separate lists ───────────
    public function index(Request $request)
    {
        if ($request->query('filter') === 'cottages') {
            $params = [];
            $variant = (string) $request->query('variant');
            if ($variant !== '' && in_array($variant, UnitVariant::activeSlugs('cottage'), true)) {
                $params['variant'] = $variant;
            }

            return redirect()->route('accommodations.cottages', $params);
        }

        return $this->unitManagement($request, 'room');
    }

    public function cottages(Request $request)
    {
        return $this->unitManagement($request, 'cottage');
    }

    private function unitManagement(Request $request, string $kind)
    {
        $unitVariants = UnitVariant::forKind($kind);
        $variant = $request->query('variant', 'all');
        $allowed = array_merge(['all'], $unitVariants->pluck('slug')->all());
        if (! in_array($variant, $allowed, true)) {
            $variant = 'all';
        }

        $scoped = AccommodationUnit::query()
            ->where('unit_type', $kind)
            ->orderBy('sort_order')
            ->orderBy('unit_number');

        $query = clone $scoped;
        if ($variant !== 'all') {
            $query->where('variant', $variant);
        }

        $units = $query->get();
        $variantCards = $unitVariants->map(fn ($variant) => [
            'slug'  => $variant->slug,
            'label' => $variant->label,
            'count' => (clone $scoped)->where('variant', $variant->slug)->count(),
        ])->values();
        $stats = [
            'total'     => (clone $scoped)->count(),
            'available' => (clone $scoped)->available()->count(),
        ];
        $amenityItems = AmenityItem::forKind($kind);
        $takenNumbers = $this->takenUnitNumbers($kind);
        $nextNumber = $this->nextUnitNumber($takenNumbers);
        $numberPrefix = self::unitNumberPrefix($kind);
        $unitNumberMap = (clone $scoped)->pluck('unit_number', 'id')
            ->map(fn ($name) => self::trailingNumber((string) $name))
            ->filter()
            ->map(fn ($number, $id) => ['id' => $id, 'number' => $number])
            ->values();

        return view('accommodations.index', compact(
            'units', 'variant', 'stats', 'variantCards', 'kind', 'unitVariants', 'amenityItems',
            'nextNumber', 'numberPrefix', 'unitNumberMap'
        ));
    }

    private function redirectToUnitList(AccommodationUnit $unit)
    {
        $route = $unit->unit_type === 'cottage' ? 'accommodations.cottages' : 'accommodations.index';

        return redirect()->route($route);
    }

    // ─── Admin: Store new unit ────────────────────────────────────────
    public function store(Request $request)
    {
        $allowedVariants = $this->variantSlugs($request->input('unit_type'));
        $data = $request->validate([
            'unit_number'       => 'required|string|max:50',
            'unit_type'         => 'required|in:room,cottage',
            'variant'           => $allowedVariants !== [] ? ['required', Rule::in($allowedVariants)] : ['nullable', 'string', 'max:40'],
            'floor_area_sqm'    => 'nullable|numeric|min:1',
            'bed_configuration' => 'nullable|string|max:100',
            'max_adults'        => 'exclude_if:unit_type,cottage|required|integer|min:1|max:50',
            'max_children'      => 'exclude_if:unit_type,cottage|nullable|integer|min:0|max:50',
            'max_guests'        => 'exclude_unless:unit_type,cottage|required|integer|min:1|max:50',
            'extra_guests_allowed' => 'nullable|integer|min:0|max:20',
            'extra_guest_max_age'  => 'nullable|integer|min:0|max:17',
            'extra_guest_fee'      => 'nullable|numeric|min:0|max:100000',
            'amenities'         => 'nullable|string',
            'description'       => 'nullable|string',
            'price_per_night'   => 'required|numeric|min:0',
            'price_per_hour'    => 'exclude_if:unit_type,cottage|required|numeric|min:0',
            'tour_video'        => 'nullable|file|mimes:mp4,webm,ogv,mov,qt,m4v|max:204800',
            'remove_tour_video' => 'nullable|boolean',
            'images.*'          => 'nullable|image|max:5120',
            'remove_images'     => 'nullable|array|max:50',
            'remove_images.*'   => 'string|max:500',
            'sort_order'        => 'nullable|integer',
            'is_available'      => 'nullable|boolean',
        ], $this->unitValidationMessages());
        $data = $this->cottageGuests($data);

        $data['unit_number'] = trim($data['unit_number']);
        if (ctype_digit($data['unit_number'])) {
            $data['unit_number'] = self::unitNumberPrefix($data['unit_type']).' '.(int) $data['unit_number'];
        }
        $this->ensureUnitNameIsFree($data['unit_type'], $data['unit_number']);

        // Parse amenities (newline-separated string → array)
        $amenitiesArray = [];
        if (!empty($data['amenities'])) {
            $amenitiesArray = array_values(array_filter(
                array_map('trim', explode("\n", $data['amenities']))
            ));
        }

        // Handle tour video upload
        $tourVideoPath = null;
        if ($request->hasFile('tour_video')) {
            $tourVideoPath = $request->file('tour_video')->store('accommodation-tours', 'public');
        }

        // Handle images upload
        $imagePaths = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $img) {
                $imagePaths[] = $img->store('accommodation-images', 'public');
            }
        }

        $unit = AccommodationUnit::create([
            'unit_number'       => $data['unit_number'],
            'unit_type'         => $data['unit_type'],
            'variant'           => (string) ($data['variant'] ?? ''),
            'floor_area_sqm'    => filled($data['floor_area_sqm'] ?? null) ? $data['floor_area_sqm'] : null,
            'bed_configuration' => $data['bed_configuration'] ?? null,
            'max_adults'        => $data['max_adults'],
            'max_children'      => (int) ($data['max_children'] ?? 0),
            'max_occupancy'     => $data['max_adults'] + (int) ($data['max_children'] ?? 0),
            'extra_guests_allowed' => (int) ($data['extra_guests_allowed'] ?? 0),
            'extra_guest_max_age'  => ((int) ($data['extra_guests_allowed'] ?? 0) > 0 && filled($data['extra_guest_max_age'] ?? null))
                ? (int) $data['extra_guest_max_age']
                : null,
            'extra_guest_fee'      => (int) ($data['extra_guests_allowed'] ?? 0) > 0
                ? round((float) ($data['extra_guest_fee'] ?? 0), 2)
                : 0,
            'amenities'         => $amenitiesArray,
            'description'       => $data['description'] ?? null,
            'images'            => $imagePaths,
            'tour_video_path'   => $tourVideoPath,
            'price_per_night'   => $data['price_per_night'],
            'price_per_hour'    => $data['unit_type'] === 'cottage' ? null : $data['price_per_hour'],
            'is_available'      => $request->boolean('is_available', true),
            'sort_order'        => $data['sort_order'] ?? 0,
        ]);

        AuditLog::log('accommodation_unit_created', $unit, null, $unit->toArray());
        app(\App\Services\SupabaseSyncService::class)->pushUnit($unit);

        return $this->redirectToUnitList($unit)
            ->with('success', "Unit {$unit->unit_number} created successfully!");
    }

    // ─── Admin: Update unit ───────────────────────────────────────────
    public function update(Request $request, AccommodationUnit $accommodation)
    {
        $allowedVariants = $this->variantSlugs($request->input('unit_type'), $accommodation->variant);
        $data = $request->validate([
            'unit_number'       => 'required|string|max:50',
            'unit_type'         => 'required|in:room,cottage',
            'variant'           => $allowedVariants !== [] ? ['required', Rule::in($allowedVariants)] : ['nullable', 'string', 'max:40'],
            'floor_area_sqm'    => 'nullable|numeric|min:1',
            'bed_configuration' => 'nullable|string|max:100',
            'max_adults'        => 'exclude_if:unit_type,cottage|required|integer|min:1|max:50',
            'max_children'      => 'exclude_if:unit_type,cottage|nullable|integer|min:0|max:50',
            'max_guests'        => 'exclude_unless:unit_type,cottage|required|integer|min:1|max:50',
            'extra_guests_allowed' => 'nullable|integer|min:0|max:20',
            'extra_guest_max_age'  => 'nullable|integer|min:0|max:17',
            'extra_guest_fee'      => 'nullable|numeric|min:0|max:100000',
            'amenities'         => 'nullable|string',
            'description'       => 'nullable|string',
            'price_per_night'   => 'required|numeric|min:0',
            'price_per_hour'    => 'exclude_if:unit_type,cottage|required|numeric|min:0',
            'tour_video'        => 'nullable|file|mimes:mp4,webm,ogv,mov,qt,m4v|max:204800',
            'remove_tour_video' => 'nullable|boolean',
            'images.*'          => 'nullable|image|max:5120',
            'remove_images'     => 'nullable|array|max:50',
            'remove_images.*'   => 'string|max:500',
            'sort_order'        => 'nullable|integer',
            'is_available'      => 'nullable|boolean',
        ], $this->unitValidationMessages());
        $data = $this->cottageGuests($data);

        $data['unit_number'] = trim($data['unit_number']);
        if ($data['unit_number'] !== $accommodation->unit_number || $data['unit_type'] !== $accommodation->unit_type) {
            $this->ensureUnitNameIsFree($data['unit_type'], $data['unit_number'], $accommodation->id);
        }

        $amenitiesArray = [];
        if (!empty($data['amenities'])) {
            $amenitiesArray = array_values(array_filter(
                array_map('trim', explode("\n", $data['amenities']))
            ));
        }

        $tourVideoPath = $accommodation->tour_video_path;
        if ($request->hasFile('tour_video')) {
            if ($tourVideoPath && ! str_starts_with($tourVideoPath, 'http')) {
                Storage::disk('public')->delete($tourVideoPath);
            }
            $tourVideoPath = $request->file('tour_video')->store('accommodation-tours', 'public');
        } elseif ($request->boolean('remove_tour_video') && $tourVideoPath) {
            if (! str_starts_with($tourVideoPath, 'http')) {
                Storage::disk('public')->delete($tourVideoPath);
            }
            $tourVideoPath = null;
        }

        $imagePaths = is_array($accommodation->images) ? array_values($accommodation->images) : [];
        $removeImages = array_values(array_filter(array_map('strval', (array) $request->input('remove_images', []))));
        if (! empty($removeImages)) {
            $remaining = [];
            foreach ($imagePaths as $existingPath) {
                if (in_array((string) $existingPath, $removeImages, true)) {
                    if ($existingPath && ! str_starts_with((string) $existingPath, 'http')) {
                        Storage::disk('public')->delete((string) $existingPath);
                    }
                    continue;
                }
                $remaining[] = $existingPath;
            }
            $imagePaths = $remaining;
        }
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $img) {
                $imagePaths[] = $img->store('accommodation-images', 'public');
            }
        }

        $old = $accommodation->toArray();
        $accommodation->update([
            'unit_number'       => $data['unit_number'],
            'unit_type'         => $data['unit_type'],
            'variant'           => (string) ($data['variant'] ?? ''),
            'floor_area_sqm'    => filled($data['floor_area_sqm'] ?? null) ? $data['floor_area_sqm'] : null,
            'bed_configuration' => $data['bed_configuration'] ?? null,
            'max_adults'        => $data['max_adults'],
            'max_children'      => (int) ($data['max_children'] ?? 0),
            'max_occupancy'     => $data['max_adults'] + (int) ($data['max_children'] ?? 0),
            'extra_guests_allowed' => (int) ($data['extra_guests_allowed'] ?? 0),
            'extra_guest_max_age'  => ((int) ($data['extra_guests_allowed'] ?? 0) > 0 && filled($data['extra_guest_max_age'] ?? null))
                ? (int) $data['extra_guest_max_age']
                : null,
            'extra_guest_fee'      => (int) ($data['extra_guests_allowed'] ?? 0) > 0
                ? round((float) ($data['extra_guest_fee'] ?? 0), 2)
                : 0,
            'amenities'         => $amenitiesArray,
            'description'       => $data['description'] ?? null,
            'images'            => $imagePaths,
            'tour_video_path'   => $tourVideoPath,
            'price_per_night'   => $data['price_per_night'],
            'price_per_hour'    => $data['unit_type'] === 'cottage' ? null : $data['price_per_hour'],
            'is_available'      => $request->boolean('is_available', true),
            'sort_order'        => $data['sort_order'] ?? 0,
        ]);

        AuditLog::log('accommodation_unit_updated', $accommodation, $old, $accommodation->toArray());
        app(\App\Services\SupabaseSyncService::class)->pushUnit($accommodation);

        return $this->redirectToUnitList($accommodation)
            ->with('success', "Unit {$accommodation->unit_number} updated successfully!");
    }

    // ─── Admin: Delete unit ───────────────────────────────────────────
    public function destroy(Request $request, AccommodationUnit $accommodation)
    {
        $upcoming = $accommodation->bookings()
            ->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
            ->get()
            ->reject(fn ($booking) => $booking->stayHasEnded());
        if ($upcoming->isNotEmpty()) {
            $refs = $upcoming->map(fn ($booking) => $booking->reference_no ?: '#'.$booking->id)->take(3)->implode(', ');
            $count = $upcoming->count();

            return $this->redirectToUnitList($accommodation)
                ->with('error', "{$accommodation->unit_number} cannot be deleted while it has {$count} upcoming or ongoing ".($count === 1 ? 'reservation' : 'reservations')." ({$refs}). Cancel or finish them first, or mark the unit unavailable.");
        }

        $reason = trim((string) $request->input('deleted_reason', ''));
        if ($request->has('deleted_reason') && mb_strlen($reason) < 3) {
            return $this->redirectToUnitList($accommodation)
                ->with('error', 'Please provide a clear reason (at least 3 characters) before deleting a room or cottage.');
        }

        $name = $accommodation->unit_number;
        if ($accommodation->tour_video_path) {
            Storage::disk('public')->delete($accommodation->tour_video_path);
        }
        $mysqlId = $accommodation->id;
        try {
            if ($reason !== '') {
                $accommodation->deleted_reason = mb_substr($reason, 0, 500);
                $accommodation->save();
            }
            $accommodation->delete();
        } catch (\Throwable $e) {
            report($e);

            return $this->redirectToUnitList($accommodation)
                ->with('error', "{$name} could not be deleted because a reservation is still linked to it.");
        }

        AuditLog::log('accommodation_unit_deleted', $accommodation, null, $reason !== '' ? ['reason' => $reason] : null);
        app(\App\Services\SupabaseSyncService::class)->deleteUnit($mysqlId);

        return $this->redirectToUnitList($accommodation)
            ->with('success', "Unit {$name} deleted.".($reason !== '' ? " Reason: {$reason}" : ''));
    }

    // ─── Admin: Unit schedule & reservation calendar JSON ─────────────
    public function schedule(AccommodationUnit $accommodation)
    {
        $bookings = \App\Models\Booking::query()
            ->with(['user:id,name,email,phone'])
            ->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
            ->where(function ($q) use ($accommodation) {
                $q->where('accommodation_unit_id', $accommodation->id)
                    ->orWhere('booking_type', 'special_resort');
            })
            ->orderBy('check_in_date')
            ->orderBy('booking_date')
            ->get()
            ->map(function (\App\Models\Booking $b) {
                $in = $b->checkInDate()->copy()->startOfDay();
                $out = $b->checkOutDate()->copy()->startOfDay();
                $isHourly = $b->isHourly();
                $isExclusive = $b->isSpecialResort();
                $kind = $isExclusive ? 'Exclusive' : ($isHourly ? 'Hourly' : 'Nightly');

                $dates = [];
                if ($isHourly || $out->lte($in)) {
                    $dates[] = $in->format('Y-m-d');
                } else {
                    for ($d = $in->copy(); $d->lt($out); $d->addDay()) {
                        $dates[] = $d->format('Y-m-d');
                    }
                }

                return [
                    'id' => (int) $b->id,
                    'reference_no' => (string) $b->reference_no,
                    'guest_name' => (string) $b->guest_name,
                    'guest_contact' => (string) ($b->guest_contact ?: ''),
                    'kind' => $kind,
                    'booking_type' => (string) $b->booking_type,
                    'stay_type' => (string) ($b->stay_type ?? 'night'),
                    'status' => (string) $b->status,
                    'stage_label' => (string) $b->listStageLabel(),
                    'check_in' => $in->format('Y-m-d'),
                    'check_out' => $out->format('Y-m-d'),
                    'check_in_display' => $in->format('m/d/Y'),
                    'check_out_display' => $out->format('m/d/Y'),
                    'nights' => (int) ($b->nights_count ?: 1),
                    'hours' => $isHourly ? (int) ($b->hours_count ?: 1) : null,
                    'time_slot' => (string) ($b->time_slot ?: ''),
                    'guests_count' => (int) $b->guests_count,
                    'total_amount' => number_format((float) $b->total_amount, 2),
                    'dates' => $dates,
                ];
            })
            ->values();

        $unavailableBlock = null;
        if ($accommodation->hasScheduledUnavailability()) {
            $uFrom = $accommodation->unavailable_from->copy()->startOfDay();
            $uUntil = $accommodation->unavailableUntilDate();
            $uDates = [];
            for ($d = $uFrom->copy(); $d->lte($uUntil); $d->addDay()) {
                $uDates[] = $d->format('Y-m-d');
            }
            $unavailableBlock = [
                'status' => (string) $accommodation->status,
                'status_label' => $accommodation->status === AccommodationUnit::STATUS_UNDER_MAINTENANCE ? 'Under Maintenance' : 'Unavailable',
                'reason' => (string) ($accommodation->status_reason ?: ''),
                'from' => $uFrom->format('Y-m-d'),
                'until' => $uUntil->format('Y-m-d'),
                'from_display' => $uFrom->format('m/d/Y'),
                'until_display' => $uUntil->format('m/d/Y'),
                'dates' => $uDates,
            ];
        }

        return response()->json([
            'unit' => [
                'id' => (int) $accommodation->id,
                'unit_number' => (string) $accommodation->unit_number,
                'unit_type' => (string) $accommodation->unit_type,
                'variant_label' => (string) $accommodation->variant_label,
                'is_available' => (bool) $accommodation->is_available,
                'status' => (string) $accommodation->effectiveStatus(),
                'raw_status' => (string) ($accommodation->status ?: AccommodationUnit::STATUS_AVAILABLE),
                'status_label' => (string) $accommodation->statusLabel(),
                'status_reason' => (string) ($accommodation->status_reason ?: ''),
                'unavailable_from' => $accommodation->unavailable_from?->format('Y-m-d'),
                'unavailable_until' => $accommodation->unavailableUntilDate()?->format('Y-m-d'),
                'unavailable_label' => $accommodation->unavailableDateRangeLabel(),
                'has_bookings' => $accommodation->hasActiveOrUpcomingBookings(),
            ],
            'bookings' => $bookings,
            'unavailable_block' => $unavailableBlock,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    // ─── Admin: Toggle / update unit availability & status with reason ─
    public function toggleAvailability(Request $request, AccommodationUnit $accommodation)
    {
        $targetStatus = $request->input('status');
        if (! in_array($targetStatus, AccommodationUnit::STATUSES, true)) {
            $targetStatus = $accommodation->is_available
                ? AccommodationUnit::STATUS_UNAVAILABLE
                : AccommodationUnit::STATUS_AVAILABLE;
        }
        $makingAvailable = $targetStatus === AccommodationUnit::STATUS_AVAILABLE;
        $reason = trim((string) $request->input('status_reason', ''));
        $mode = (string) $request->input('unavailable_mode', '');
        $fromRaw = trim((string) $request->input('unavailable_from', ''));
        $untilRaw = trim((string) $request->input('unavailable_until', ''));
        $isScheduled = ! $makingAvailable && ($mode === 'scheduled' || $fromRaw !== '');

        $unavailableFrom = null;
        $unavailableUntil = null;

        if (! $makingAvailable) {
            if ($request->has('status') && mb_strlen($reason) < 3) {
                return $this->redirectToUnitList($accommodation)
                    ->with('error', 'Please enter a reason (at least 3 characters) explaining why this unit is unavailable or under maintenance so guests are informed.');
            }

            if ($isScheduled) {
                if ($fromRaw === '') {
                    return $this->redirectToUnitList($accommodation)
                        ->with('error', 'Please choose a start date to schedule unavailability.');
                }
                try {
                    $fromDate = \Carbon\Carbon::parse($fromRaw)->startOfDay();
                    $untilDate = $untilRaw !== '' ? \Carbon\Carbon::parse($untilRaw)->startOfDay() : $fromDate->copy();
                } catch (\Throwable) {
                    return $this->redirectToUnitList($accommodation)
                        ->with('error', 'Please enter valid unavailability dates.');
                }
                if ($untilDate->lt($fromDate)) {
                    return $this->redirectToUnitList($accommodation)
                        ->with('error', 'The end date must be on or after the start date.');
                }

                // Only check conflicts on the exact scheduled dates so other bookings don't block scheduling!
                $conflict = \App\Models\Booking::getConflictingBooking(
                    $accommodation->id,
                    $fromDate->format('Y-m-d'),
                    $untilDate->copy()->addDay()->format('Y-m-d')
                );
                if ($conflict) {
                    $cRef = $conflict->reference_no ?: '#'.$conflict->id;
                    $cIn = $conflict->checkInDate()->format('m/d/Y');
                    $targetLabel = $targetStatus === AccommodationUnit::STATUS_UNDER_MAINTENANCE ? 'under maintenance' : 'unavailable';

                    return $this->redirectToUnitList($accommodation)
                        ->with('error', "{$accommodation->unit_number} cannot be scheduled {$targetLabel} on {$fromDate->format('m/d/Y')} – {$untilDate->format('m/d/Y')} because booking {$cRef} ({$conflict->guest_name}) is on {$cIn}. Pick different dates.");
                }

                $unavailableFrom = $fromDate->format('Y-m-d');
                $unavailableUntil = $untilDate->format('Y-m-d');
            } else {
                $upcoming = $accommodation->bookings()
                    ->whereIn('status', \App\Models\Booking::ACTIVE_STATUSES)
                    ->get()
                    ->reject(fn ($booking) => $booking->stayHasEnded());
                if ($upcoming->isNotEmpty()) {
                    $refs = $upcoming->map(fn ($booking) => ($booking->reference_no ?: '#'.$booking->id).' ('.$booking->checkInDate()->format('m/d/Y').')')->take(3)->implode(', ');
                    $count = $upcoming->count();
                    $targetLabel = $targetStatus === AccommodationUnit::STATUS_UNDER_MAINTENANCE ? 'under maintenance' : 'unavailable';

                    return $this->redirectToUnitList($accommodation)
                        ->with('error', "{$accommodation->unit_number} cannot be marked {$targetLabel} because it has {$count} active or upcoming ".($count === 1 ? 'booking' : 'bookings')." ({$refs}). Use \"Schedule for specific dates\" instead to block open dates.");
                }
            }
        }

        $oldStatus = $accommodation->effectiveStatus();
        $accommodation->update([
            'is_available' => $makingAvailable ? true : $isScheduled,
            'status' => $targetStatus,
            'status_reason' => $makingAvailable ? null : ($reason !== '' ? mb_substr($reason, 0, 500) : 'Temporarily unavailable by management.'),
            'unavailable_from' => $makingAvailable ? null : $unavailableFrom,
            'unavailable_until' => $makingAvailable ? null : $unavailableUntil,
            'status_updated_at' => now(),
        ]);
        AuditLog::log('accommodation_unit_status_updated', $accommodation, ['status' => $oldStatus], [
            'status' => $targetStatus,
            'reason' => $accommodation->status_reason,
            'unavailable_from' => $unavailableFrom,
            'unavailable_until' => $unavailableUntil,
        ]);
        app(\App\Services\SupabaseSyncService::class)->pushUnit($accommodation->fresh());

        $label = strtolower($accommodation->statusLabel());
        $rangeNote = $accommodation->unavailableDateRangeLabel() ? ' ('.$accommodation->unavailableDateRangeLabel().')' : '';
        return $this->redirectToUnitList($accommodation)
            ->with('success', "{$accommodation->unit_number} is now {$label}{$rangeNote}.".(! $makingAvailable && $accommodation->status_reason ? " Reason: {$accommodation->status_reason}" : ''));
    }

    // ─── Tourist: Browse all accommodations ───────────────────────────
    public function guestIndex(Request $request)
    {
        $filter = $request->filter ?? 'all';
        $variant = (string) ($request->variant ?? 'all');

        if (! in_array($filter, ['all', 'rooms', 'cottages'], true)) {
            $filter = 'all';
        }

        $activeVariants = UnitVariant::ready()
            ? UnitVariant::active()
                ->when($filter === 'rooms', fn ($q) => $q->whereIn('applies_to', ['both', 'room']))
                ->when($filter === 'cottages', fn ($q) => $q->whereIn('applies_to', ['both', 'cottage']))
                ->get()
            : collect();

        $allowedVariantSlugs = $activeVariants->pluck('slug')->all();
        if ($variant !== 'all' && ! in_array($variant, $allowedVariantSlugs, true)) {
            $variant = 'all';
        }

        $query = AccommodationUnit::available()->orderBy('unit_type')->orderBy('sort_order');
        if ($filter === 'rooms') $query->rooms();
        elseif ($filter === 'cottages') $query->cottages();
        if ($variant !== 'all') {
            $query->where('variant', $variant);
        }

        $units = $query->get();

        $inCategory = AccommodationUnit::available();
        if ($filter === 'rooms') $inCategory->rooms();
        elseif ($filter === 'cottages') $inCategory->cottages();

        $variantFilters = $activeVariants->map(fn (UnitVariant $v) => [
            'slug'      => $v->slug,
            'label'     => $v->label,
            'is_deluxe' => (bool) $v->is_deluxe,
            'count'     => (clone $inCategory)->where('variant', $v->slug)->count(),
        ])->values();

        $counts = [
            'all' => AccommodationUnit::available()->count(),
            'rooms' => AccommodationUnit::available()->rooms()->count(),
            'cottages' => AccommodationUnit::available()->cottages()->count(),
            'standard' => (clone $inCategory)->normal()->count(),
            'deluxe' => (clone $inCategory)->premium()->count(),
        ];

        return view('tourist.accommodations', compact('units', 'filter', 'variant', 'counts', 'variantFilters'));
    }

    // ─── Tourist: View individual unit detail ─────────────────────────
    public function guestDetail(AccommodationUnit $unit)
    {
        // Load similar units for "You may also like" section
        $similar = AccommodationUnit::available()
            ->where('id', '!=', $unit->id)
            ->where('unit_type', $unit->unit_type)
            ->orderBy('sort_order')
            ->take(3)
            ->get();

        return view('tourist.accommodation-detail', compact('unit', 'similar'));
    }

    private function variantSlugs(mixed $kind, ?string $current = null): array
    {
        $slugs = UnitVariant::activeSlugs(is_string($kind) && $kind !== '' ? $kind : 'room');
        if ($current && ! in_array($current, $slugs, true)) {
            $slugs[] = $current;
        }

        return $slugs;
    }

    public static function unitNumberPrefix(string $kind): string
    {
        return $kind === 'cottage' ? 'COTTAGE' : 'ROOM';
    }

    private static function trailingNumber(string $name): ?int
    {
        return preg_match('/(\d+)\s*$/', $name, $match) ? (int) $match[1] : null;
    }

    private function takenUnitNumbers(string $kind, ?int $ignoreId = null): array
    {
        return AccommodationUnit::query()
            ->where('unit_type', $kind)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->pluck('unit_number')
            ->map(fn ($name) => self::trailingNumber((string) $name))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function nextUnitNumber(array $taken): int
    {
        $next = 1;
        while (in_array($next, $taken, true)) {
            $next++;
        }

        return $next;
    }

    private function ensureUnitNameIsFree(string $kind, string $name, ?int $ignoreId = null): void
    {
        $number = self::trailingNumber($name);
        $prefix = self::unitNumberPrefix($kind);

        if ($number !== null) {
            $taken = $this->takenUnitNumbers($kind, $ignoreId);
            if (in_array($number, $taken, true)) {
                throw ValidationException::withMessages([
                    'unit_number' => "{$prefix} {$number} is already taken. The next free number is {$prefix} {$this->nextUnitNumber($taken)}.",
                ]);
            }

            return;
        }

        $duplicate = AccommodationUnit::query()
            ->where('unit_type', $kind)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->whereRaw('LOWER(TRIM(unit_number)) = ?', [mb_strtolower(trim($name))])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['unit_number' => "{$name} is already taken."]);
        }
    }

    private function unitValidationMessages(): array
    {
        $limit = ini_get('upload_max_filesize') ?: '256M';

        return [
            'tour_video.uploaded' => "The tour video is larger than the server allows ({$limit}). Compress it to an MP4 under that size, then save again.",
            'tour_video.mimes' => 'The tour video must be an MP4, WebM, or MOV file.',
            'tour_video.max' => 'The tour video must be 200 MB or smaller.',
            'max_adults.required' => 'Enter how many adults this unit fits.',
            'max_adults.min' => 'A unit must fit at least 1 adult.',
            'max_guests.required' => 'Enter how many guests this cottage fits.',
            'max_guests.min' => 'A cottage must fit at least 1 guest.',
            'price_per_hour.required' => 'Enter the hourly rate for this room.',
        ];
    }

    /** Cottages only ask for a guest total; any guest may be an adult or a child. */
    private function cottageGuests(array $data): array
    {
        if (($data['unit_type'] ?? null) === 'cottage') {
            $data['max_adults'] = (int) $data['max_guests'];
            $data['max_children'] = 0;
        }
        unset($data['max_guests']);

        return $data;
    }
}
