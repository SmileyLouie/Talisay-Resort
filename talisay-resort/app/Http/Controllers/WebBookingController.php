<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Models\ReservationHold;
use Illuminate\Http\Request;

class WebBookingController extends WebControllers
{
    public function index(Request $request) { return $this->bookingsIndex($request); }
    public function checkIns(Request $request) { return $this->checkInsIndex($request); }
    public function manualStore(Request $request) { return $this->manualBookingStore($request); }
    public function unitAvailability(Request $request) { return $this->manualUnitAvailability($request); }
    public function updateStatus(Request $request, Booking $booking) { return $this->updateBookingStatus($request, $booking); }
    public function recordPayment(Request $request, Booking $booking) { return $this->recordBookingPayment($request, $booking); }
    public function checkIn(Request $request, Booking $booking) { return $this->checkInBooking($request, $booking); }
    public function checkOut(Request $request, Booking $booking) { return $this->checkOutBooking($request, $booking); }
    public function cancel(Request $request, Booking $booking) { return $this->cancelBookingAction($request, $booking); }
    public function verifyDiscount(Request $request, Booking $booking) { return $this->verifyBookingDiscount($request, $booking); }
    public function approveSpecialBooking(Request $request, Booking $booking) { return $this->approveSpecialResortBooking($request, $booking); }
    public function rejectSpecialBooking(Request $request, Booking $booking) { return $this->rejectSpecialResortBooking($request, $booking); }
    public function storeExclusive(Request $request) { return $this->storeExclusiveBooking($request); }
    public function updateExclusive(Request $request, Booking $booking) { return $this->updateExclusiveBooking($request, $booking); }
    public function update(Request $request, Booking $booking) { return $this->updateRegularBooking($request, $booking); }
    public function addItems(Request $request, Booking $booking) { return $this->addBookingItems($request, $booking); }
    public function removeItem(Request $request, Booking $booking, \App\Models\BookingActivity $bookingActivity) { return $this->removeBookingItem($request, $booking, $bookingActivity); }
    public function destroy(Booking $booking) { return $this->destroyBooking($booking); }
    public function extensionsIndex(Request $request) { return $this->bookingExtensionsIndex($request); }
    public function approveExtension(Request $request, BookingExtension $extension) { return $this->approveBookingExtension($request, $extension); }
    public function rejectExtension(Request $request, BookingExtension $extension) { return $this->rejectBookingExtension($request, $extension); }
    public function scheduleRequestsIndex(Request $request) { return $this->bookingScheduleRequestsIndex($request); }
    public function approveScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest) { return $this->approveBookingScheduleRequest($request, $scheduleRequest); }
    public function rejectScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest) { return $this->rejectBookingScheduleRequest($request, $scheduleRequest); }
    public function expirationsIndex(Request $request) { return $this->bookingExpirationsIndex($request); }
    public function runExpirations(Request $request) { return $this->runBookingExpirations($request); }
    public function releaseHold(Request $request, ReservationHold $hold) { return $this->releaseReservationHold($request, $hold); }

    public function toggleGuestCheckIn(Request $request, Booking $booking, \App\Models\BookingGuest $guest)
    {
        abort_unless((int) $guest->booking_id === (int) $booking->id, 404);

        $guest->checked_in_at = $guest->checked_in_at ? null : now('Asia/Manila');
        $guest->save();

        $total = $booking->guests()->count();
        $checkedIn = $booking->guests()->whereNotNull('checked_in_at')->count();

        if ($request->expectsJson()) {
            return response()->json([
                'ok'               => true,
                'checked_in'       => $guest->checked_in_at !== null,
                'checked_in_at'    => $guest->checked_in_at?->timezone('Asia/Manila')->format('m/d/Y g:i A'),
                'checked_in_count' => $checkedIn,
                'total_count'      => $total,
            ]);
        }

        return back()->with('success', $guest->fullName() . ($guest->checked_in_at ? ' marked as arrived.' : ' unmarked.'));
    }

    public function receiptPdf(Booking $booking)
    {
        $booking->load(['accommodationUnit', 'activities', 'payment', 'user']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'pdf.receipt',
            compact('booking') + $booking->financialSummary()
        )->download("receipt-{$booking->displayReference()}.pdf");
    }

    public function calendar(Request $request)
    {
        $monthParam = (string) $request->query('month', now('Asia/Manila')->format('Y-m'));
        try {
            $cursor = \Carbon\Carbon::createFromFormat('Y-m', $monthParam, 'Asia/Manila')->startOfMonth();
        } catch (\Throwable) {
            $cursor = now('Asia/Manila')->startOfMonth();
        }

        $monthStart = $cursor->copy()->startOfMonth();
        $monthEnd = $cursor->copy()->endOfMonth();
        $daysInMonth = $cursor->daysInMonth;
        $days = collect(range(1, $daysInMonth))->map(fn (int $d) => $monthStart->copy()->day($d));

        $typeFilter = (string) $request->query('type', 'all');
        $unitsQuery = \App\Models\AccommodationUnit::query()
            ->orderByRaw("CASE WHEN unit_type = 'room' THEN 0 ELSE 1 END")
            ->orderBy('sort_order')
            ->orderBy('unit_number');
        if (in_array($typeFilter, ['room', 'cottage'], true)) {
            $unitsQuery->where('unit_type', $typeFilter);
        }
        $units = $unitsQuery->get();

        $activeStatuses = [
            Booking::STATUS_PENDING,
            Booking::STATUS_PAID,
            Booking::STATUS_CHECKED_IN,
            Booking::STATUS_CHECKED_OUT,
            Booking::STATUS_COMPLETED,
        ];

        $bookings = Booking::with(['user', 'accommodationUnit'])
            ->whereIn('status', $activeStatuses)
            ->where(function ($q) use ($monthStart, $monthEnd) {
                $q->whereDate('check_in_date', '<=', $monthEnd->toDateString())
                    ->whereDate(\Illuminate\Support\Facades\DB::raw('coalesce(check_out_date, check_in_date, booking_date)'), '>=', $monthStart->toDateString());
            })
            ->get();

        $grid = [];
        $exclusiveByDay = [];
        foreach ($bookings as $b) {
            $in = $b->checkInDate()->copy()->startOfDay();
            $out = $b->isHourly()
                ? $in->copy()->addDay()
                : $b->checkOutDate()->copy()->startOfDay();
            if ($out->lte($in)) {
                $out = $in->copy()->addDay();
            }

            $d = $in->copy()->max($monthStart);
            $last = $out->copy()->subDay()->min($monthEnd);
            while ($d->lte($last)) {
                $dayKey = $d->toDateString();
                if ($b->isSpecialResort()) {
                    $exclusiveByDay[$dayKey] = $b;
                } elseif ($b->accommodation_unit_id) {
                    $grid[$b->accommodation_unit_id][$dayKey][] = $b;
                }
                $d->addDay();
            }
        }

        return view('bookings.calendar', [
            'cursor' => $cursor,
            'prevMonth' => $cursor->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $cursor->copy()->addMonth()->format('Y-m'),
            'days' => $days,
            'units' => $units,
            'grid' => $grid,
            'exclusiveByDay' => $exclusiveByDay,
            'typeFilter' => $typeFilter,
            'todayStr' => now('Asia/Manila')->toDateString(),
        ]);
    }
}
