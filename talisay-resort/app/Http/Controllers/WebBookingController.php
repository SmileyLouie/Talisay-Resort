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
    public function manualStore(Request $request) { return $this->manualBookingStore($request); }
    public function unitAvailability(Request $request) { return $this->manualUnitAvailability($request); }
    public function updateStatus(Request $request, Booking $booking) { return $this->updateBookingStatus($request, $booking); }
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
}
