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
}
