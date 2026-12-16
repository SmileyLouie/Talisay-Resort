<?php

namespace App\Http\Controllers;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\HousekeepingTask;
use App\Models\Payment;
use App\Models\Review;
use App\Models\StaffPermission;
use App\Services\HousekeepingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends WebControllers
{
    public function index()
    {
        return $this->dashboardIndex();
    }

    /**
     * Dynamic Staff Dashboard based on assigned RBAC modules and permissions.
     */
    public function staffDashboard(Request $request)
    {
        $staff = Auth::user();

        // Redirect admin to admin dashboard
        if ($staff->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $assignedModules = $staff->assignedModules();

        $data = [
            'staff'           => $staff,
            'assignedModules' => $assignedModules,
            'moduleRegistry'  => StaffPermission::MODULES,
        ];

        // 1. Booking Data (if assigned)
        if ($staff->hasModuleAccess('bookings')) {
            $today = now('Asia/Manila')->format('Y-m-d');
            $data['todaysBookings'] = Booking::leadOnly()->where(function ($q) use ($today) {
                    $q->whereDate('check_in_date', $today)
                      ->orWhere(function ($q2) use ($today) {
                          $q2->whereNull('check_in_date')->whereDate('booking_date', $today);
                      });
                })
                ->with(['user', 'accommodationUnit', 'guests'])
                ->orderBy('created_at', 'desc')
                ->take(8)
                ->get();

            $todayArrivalsQ = Booking::leadOnly()->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW])
                ->where(function ($q) use ($today) {
                    $q->whereDate('check_in_date', $today)
                      ->orWhere(function ($q2) use ($today) {
                          $q2->whereNull('check_in_date')->whereDate('booking_date', $today);
                      });
                });

            $data['bookingStats'] = [
                'today_count'   => (clone $todayArrivalsQ)->count(),
                'pending_count' => Booking::leadOnly()->where('status', Booking::STATUS_PENDING)->count(),
                'checked_in'    => Booking::leadOnly()->where('status', Booking::STATUS_CHECKED_IN)->count(),
                'total_guests'  => (int) (clone $todayArrivalsQ)->get()->sum(fn($b) => $b->groupGuestsCount()),
            ];

            $data['recentReservations'] = Booking::leadOnly()->with(['user', 'accommodationUnit', 'guests', 'payment'])
                ->latest()
                ->take(6)
                ->get();
        }

        // 2. Payment Data (if assigned)
        if ($staff->hasModuleAccess('payments')) {
            $data['pendingPayments'] = Payment::where('status', 'pending')
                ->with(['booking.user', 'booking.discountClaims'])
                ->latest()
                ->take(8)
                ->get();

            $data['paymentStats'] = [
                'pending_count'   => Payment::where('status', 'pending')->count(),
                'verified_today'  => Payment::where('status', 'success')->whereDate('updated_at', today())->count(),
                'today_collected' => Payment::revenueBetween(today(), now()->endOfDay()),
                'pending_refunds' => \App\Models\RefundRequest::ready()
                    ? \App\Models\RefundRequest::where('status', \App\Models\RefundRequest::STATUS_PENDING)->count()
                    : 0,
            ];
        }

        // 3. Room & Cottage data (if assigned)
        if ($staff->hasModuleAccess('accommodations')) {
            $data['units'] = AccommodationUnit::with(['bookings' => fn($q) => $q->whereIn('status', ['paid', 'checked_in'])])
                ->orderBy('unit_number')
                ->get();

            $data['unitStats'] = [
                'total'     => AccommodationUnit::count(),
                'available' => AccommodationUnit::where('is_available', true)->count(),
                'occupied'  => AccommodationUnit::whereHas('bookings', fn($q) => $q->listStage('check_in'))->count(),
            ];
        }


        // 4. Housekeeping Data (if assigned)
        if ($staff->hasModuleAccess('housekeeping')) {
            $data['hkStats'] = app(HousekeepingService::class)->dashboardStats($staff);
            $data['hkTasks'] = HousekeepingTask::with(['unit', 'assignee'])
                ->where('assigned_to', $staff->id)
                ->whereNotIn('status', ['approved', 'rejected'])
                ->latest()
                ->take(6)
                ->get();
        }

        // 5. Reviews Moderation Data (if assigned)
        if ($staff->hasModuleAccess('reviews')) {
            $data['pendingReviews'] = Review::with(['user', 'booking.accommodationUnit'])
                ->latest()
                ->take(5)
                ->get();
            $data['pendingReviewsCount'] = Review::count();
        }

        return view('staff.dashboard', $data);
    }
}
