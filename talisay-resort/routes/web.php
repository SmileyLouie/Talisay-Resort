<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\WebAuthController;
use App\Http\Controllers\WebBookingController;
use App\Http\Controllers\WebPaymentController;
use App\Http\Controllers\WebChatbotController;
use App\Http\Controllers\WebTourController;
use App\Http\Controllers\WebGalleryController;
use App\Http\Controllers\WebReviewController;
use App\Http\Controllers\WebReportController;
use App\Http\Controllers\WebUserController;
use App\Http\Controllers\WebProfileController;
use App\Http\Controllers\WebSettingsController;
use App\Http\Controllers\WebTouristPortalController;
use App\Http\Controllers\WebAccommodationController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\WebStaffManagementController;
use App\Http\Controllers\PublicPagesController;
use App\Http\Controllers\WebFileMaintenanceController;
use App\Http\Controllers\WebActivityController;
use App\Http\Controllers\XenditController;
use App\Http\Controllers\PracticeGcashController;
use App\Http\Controllers\LocalGcashController;
use App\Http\Controllers\WebHousekeepingController;
use App\Http\Controllers\WebNotificationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Public storage fallback: serves files on the public disk if the web server did not resolve the symlink directly,
// avoiding Laravel's signed storage.local 403 Forbidden response for uploaded receipts, IDs, and resort media.
Route::get('/storage/{path}', function (string $path) {
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if ($clean === '' || str_contains($clean, '..')) {
        abort(404);
    }
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    if (! $disk->exists($clean)) {
        abort(404);
    }
    $root = realpath($disk->path(''));
    $full = realpath($disk->path($clean));
    if (! $root || ! $full || ! is_file($full) || ! str_starts_with($full, $root.DIRECTORY_SEPARATOR)) {
        abort(404);
    }

    return response()->file($full, [
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*')->name('public.storage.serve');

// ── Public guest pages (no login needed) ────────────────────────────────
Route::get('/', [PublicPagesController::class, 'home'])->name('home');
Route::get('/about', [PublicPagesController::class, 'about'])->name('public.about');
Route::get('/about/gallery', [PublicPagesController::class, 'aboutGallery'])->middleware('throttle:60,1')->name('public.about.gallery');
Route::get('/rooms', [PublicPagesController::class, 'rooms'])->name('public.rooms');
Route::get('/cottages', [PublicPagesController::class, 'cottages'])->name('public.cottages');
Route::get('/activities', [PublicPagesController::class, 'activities'])->name('public.activities');
Route::get('/activities/{activity}', [PublicPagesController::class, 'activity'])->whereNumber('activity')->name('public.activity');
Route::get('/booking', [PublicPagesController::class, 'booking'])->name('public.booking');
Route::get('/booking/availability', [PublicPagesController::class, 'bookingAvailability'])->middleware('throttle:120,1')->name('public.booking.availability');
Route::get('/booking/hours', [PublicPagesController::class, 'bookingHours'])->middleware('throttle:60,1')->name('public.booking.hours');
Route::get('/booking/exclusive', [PublicPagesController::class, 'exclusive'])->name('public.booking.exclusive');
Route::view('/app/payment-return', 'public.app-payment-return')->name('mobile.payment-return');
Route::get('/pay/open/{method}', [LocalGcashController::class, 'launchApp'])
    ->where('method', 'gcash|gotyme')
    ->name('wallet.app.launch');
Route::get('/gcash/pay/{token}', [LocalGcashController::class, 'show'])->name('gcash.qr.checkout');
Route::post('/gcash/pay/{token}/confirm', [LocalGcashController::class, 'confirm'])->middleware('throttle:20,1')->name('gcash.qr.confirm');
Route::get('/stay/{unit}', [PublicPagesController::class, 'unit'])->name('public.unit');
Route::get('/guest-reviews', [PublicPagesController::class, 'reviews'])->name('public.reviews');
Route::get('/contact', [PublicPagesController::class, 'contact'])->name('public.contact');
Route::get('/terms', [PublicPagesController::class, 'terms'])->name('public.terms');

// Authentication Routes
Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
Route::post('/login', [WebAuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::get('/register', [WebAuthController::class, 'showRegister'])->name('register');
Route::get('/auth/{provider}', [SocialAuthController::class, 'redirect'])
    ->where('provider', 'google|facebook')
    ->middleware('throttle:20,1')
    ->name('auth.social.redirect');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->where('provider', 'google|facebook')
    ->middleware('throttle:20,1')
    ->name('auth.social.callback');
Route::post('/register', [WebAuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
Route::post('/register/check', [\App\Http\Controllers\Api\MobileClientController::class, 'checkSignup'])->middleware('throttle:90,1')->name('register.check');
Route::post('/validate/field', [\App\Http\Controllers\Api\MobileClientController::class, 'checkSignup'])->middleware('throttle:120,1')->name('field.check');
Route::get('/forgot-password', [WebAuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password', [WebAuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [WebAuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-password', [WebAuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');

// Public Routes
Route::get('/tour', [WebTourController::class, 'viewer'])->name('tour.viewer');
Route::post('/xendit/webhook', [XenditController::class, 'webhook'])->middleware('throttle:120,1')->name('xendit.webhook');

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');

    // Profile
    Route::get('/booking/resume', function (\Illuminate\Http\Request $request) {
        return redirect()->route('public.booking', $request->query());
    })->name('public.booking.resume');

    Route::get('/profile', [WebProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [WebProfileController::class, 'update'])->middleware('throttle:10,1')->name('profile.update');
    Route::put('/profile/password', [WebProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');
    Route::delete('/profile/avatar', [WebProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::post('/profile/verify', [WebProfileController::class, 'verifyChange'])->middleware('throttle:15,1')->name('profile.verify');
    Route::post('/profile/verify/resend', [WebProfileController::class, 'resendCode'])->middleware('throttle:6,1')->name('profile.verify.resend');
    Route::delete('/profile/verify', [WebProfileController::class, 'cancelChange'])->name('profile.verify.cancel');

    // Notifications
    Route::get('/notifications/pulse', [App\Http\Controllers\Api\NotificationController::class, 'pulse'])->name('notifications.pulse');
    Route::post('/notifications/{id}/read', [App\Http\Controllers\Api\NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [App\Http\Controllers\Api\NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // Dashboard - Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    });

    // Dashboard - Staff
    Route::middleware('role:staff')->prefix('staff')->name('staff.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'staffDashboard'])->name('dashboard');
    });

    // Shared Dashboard & Operations (both admin & staff, guarded by granular RBAC permissions)
    Route::middleware('role:admin,staff')->group(function () {
        // Dedicated Notifications Page (paginated 8 per page)
        Route::get('/notifications', [WebNotificationController::class, 'index'])->name('admin.notifications.index');
        Route::post('/notifications/{notification}/web-read', [WebNotificationController::class, 'markRead'])->name('admin.notifications.read');
        Route::post('/notifications/web-read-all', [WebNotificationController::class, 'markAllRead'])->name('admin.notifications.read-all');
        Route::delete('/notifications/{notification}', [WebNotificationController::class, 'destroy'])->name('admin.notifications.destroy');

        // Global instant auto-search (Admin & Staff)
        Route::get('/admin/global-search', [\App\Http\Controllers\WebGlobalSearchController::class, 'search'])->name('admin.global-search');

        // Bookings
        Route::get('/bookings', [WebBookingController::class, 'index'])->middleware('permission:bookings,view')->name('bookings.index');
        Route::get('/bookings/check-ins', [WebBookingController::class, 'checkIns'])->middleware('permission:bookings,view')->name('bookings.checkins');
        Route::get('/bookings/calendar', [WebBookingController::class, 'calendar'])->middleware('permission:bookings,view')->name('bookings.calendar');
        Route::get('/bookings/{booking}/receipt/pdf', [WebBookingController::class, 'receiptPdf'])->middleware('permission:bookings,view')->name('bookings.receipt.pdf');
        Route::post('/bookings/manual', [WebBookingController::class, 'manualStore'])->middleware('permission:bookings,create')->name('bookings.manual-store');
        Route::get('/bookings/unit-availability', [WebBookingController::class, 'unitAvailability'])->middleware('permission:bookings,create')->name('bookings.unit-availability');
        Route::post('/bookings/exclusive', [WebBookingController::class, 'storeExclusive'])->middleware('permission:bookings,create')->name('bookings.exclusive-store');
        Route::put('/bookings/{booking}/exclusive', [WebBookingController::class, 'updateExclusive'])->middleware('permission:bookings,edit')->name('bookings.exclusive-update');
        Route::put('/bookings/{booking}', [WebBookingController::class, 'update'])->middleware('permission:bookings,edit')->name('bookings.update');
        Route::post('/bookings/{booking}/add-items', [WebBookingController::class, 'addItems'])->middleware('permission:bookings,edit')->name('bookings.add-items');
        Route::delete('/bookings/{booking}/items/{bookingActivity}', [WebBookingController::class, 'removeItem'])->middleware('permission:bookings,edit')->name('bookings.remove-item');
        Route::delete('/bookings/{booking}', [WebBookingController::class, 'destroy'])->middleware('permission:bookings,delete')->name('bookings.destroy');
        Route::patch('/bookings/{booking}/status', [WebBookingController::class, 'updateStatus'])->middleware('permission:bookings,confirm')->name('bookings.update-status');
        Route::post('/bookings/{booking}/record-payment', [WebBookingController::class, 'recordPayment'])->middleware('permission:payments,verify')->name('bookings.record-payment');
        Route::post('/bookings/{booking}/check-in', [WebBookingController::class, 'checkIn'])->middleware('permission:bookings,check_in_out')->name('bookings.check-in');
        Route::post('/bookings/{booking}/guests/{guest}/toggle-checkin', [WebBookingController::class, 'toggleGuestCheckIn'])->middleware('permission:bookings,check_in_out')->name('bookings.guests.toggle-checkin');
        Route::post('/bookings/{booking}/check-out', [WebBookingController::class, 'checkOut'])->middleware('permission:bookings,check_in_out')->name('bookings.check-out');
        Route::post('/bookings/{booking}/cancel', [WebBookingController::class, 'cancel'])->middleware('permission:bookings,cancel')->name('bookings.cancel');
        Route::post('/bookings/{booking}/cancellation-requests/{cancellationRequest}/approve', [\App\Http\Controllers\WebCancellationRequestController::class, 'approve'])->middleware('permission:bookings,cancel')->name('bookings.cancellation-requests.approve');
        Route::post('/bookings/{booking}/cancellation-requests/{cancellationRequest}/decline', [\App\Http\Controllers\WebCancellationRequestController::class, 'decline'])->middleware('permission:bookings,cancel')->name('bookings.cancellation-requests.decline');
        Route::post('/bookings/{booking}/discount-verify', [WebBookingController::class, 'verifyDiscount'])->middleware('permission:bookings,confirm')->name('bookings.discount-verify');
        Route::get('/bookings/{booking}/discount-claims/{claim}/preview', [WebBookingController::class, 'previewDiscountClaim'])->middleware('permission:bookings,confirm')->name('bookings.discount-claim-preview');
        Route::post('/bookings/{booking}/discount-claims/{claim}/verify', [WebBookingController::class, 'verifyDiscountClaim'])->middleware('permission:bookings,confirm')->name('bookings.discount-claim-verify');
        Route::post('/bookings/{booking}/discount-claims/approve-all', [WebBookingController::class, 'approveAllDiscountClaims'])->middleware('permission:bookings,confirm')->name('bookings.discount-claims-approve-all');
        Route::post('/bookings/{booking}/approve-special', [WebBookingController::class, 'approveSpecialBooking'])->middleware('permission:bookings,confirm')->name('bookings.approve-special');
        Route::post('/bookings/{booking}/reject-special', [WebBookingController::class, 'rejectSpecialBooking'])->middleware('permission:bookings,confirm')->name('bookings.reject-special');
        Route::get('/bookings/extensions', [WebBookingController::class, 'extensionsIndex'])->middleware('permission:bookings,view')->name('bookings.extensions');
        Route::post('/bookings/extensions/{extension}/approve', [WebBookingController::class, 'approveExtension'])->middleware('permission:bookings,edit')->name('bookings.extensions.approve');
        Route::post('/bookings/extensions/{extension}/reject', [WebBookingController::class, 'rejectExtension'])->middleware('permission:bookings,edit')->name('bookings.extensions.reject');
        Route::get('/bookings/schedule-requests', [WebBookingController::class, 'scheduleRequestsIndex'])->middleware('permission:bookings,view')->name('bookings.schedule-requests');
        Route::post('/bookings/schedule-requests/{scheduleRequest}/approve', [WebBookingController::class, 'approveScheduleRequest'])->middleware('permission:bookings,edit')->name('bookings.schedule-requests.approve');
        Route::post('/bookings/schedule-requests/{scheduleRequest}/reject', [WebBookingController::class, 'rejectScheduleRequest'])->middleware('permission:bookings,edit')->name('bookings.schedule-requests.reject');
        Route::get('/bookings/expirations', [WebBookingController::class, 'expirationsIndex'])->middleware('permission:bookings,view')->name('bookings.expirations');
        Route::post('/bookings/expirations/run', [WebBookingController::class, 'runExpirations'])->middleware('permission:bookings,edit')->name('bookings.expirations.run');
        Route::post('/bookings/expirations/holds/{hold}/release', [WebBookingController::class, 'releaseHold'])->middleware('permission:bookings,edit')->name('bookings.expirations.release');

        // Payments
        Route::get('/payments', [WebPaymentController::class, 'index'])->middleware('permission:payments,view')->name('payments.index');
        Route::get('/payments/{payment}', [WebPaymentController::class, 'show'])->middleware('permission:payments,view')->name('payments.show');
        Route::post('/payments/{payment}/approve', [WebPaymentController::class, 'approvePayment'])->middleware('permission:payments,verify')->name('payments.approve');
        Route::post('/payments/{payment}/reject', [WebPaymentController::class, 'rejectPayment'])->middleware('permission:payments,verify')->name('payments.reject');
        Route::post('/payments/{payment}/collect-cash', [WebPaymentController::class, 'collectCash'])->middleware('permission:payments,verify')->name('payments.collect-cash');
        Route::post('/payments/{payment}/refund', [WebPaymentController::class, 'refundPayment'])->middleware('permission:payments,refund')->name('payments.refund');
        Route::post('/payments/{payment}/collect-balance', [WebPaymentController::class, 'collectBalance'])->middleware('permission:payments,verify')->name('payments.collect-balance');

        Route::get('/refunds', [\App\Http\Controllers\WebRefundController::class, 'index'])->middleware('permission:payments,view')->name('refunds.index');
        Route::post('/refunds/{refundRequest}/approve', [\App\Http\Controllers\WebRefundController::class, 'approve'])->middleware('permission:payments,refund')->name('refunds.approve');
        Route::post('/refunds/{refundRequest}/mark-refunded', [\App\Http\Controllers\WebRefundController::class, 'markRefunded'])->middleware('permission:payments,refund')->name('refunds.mark-refunded');
        Route::post('/refunds/{refundRequest}/reject', [\App\Http\Controllers\WebRefundController::class, 'reject'])->middleware('permission:payments,refund')->name('refunds.reject');
        Route::post('/refunds/{refundRequest}/reopen', [\App\Http\Controllers\WebRefundController::class, 'reopen'])->middleware('permission:payments,refund')->name('refunds.reopen');
        Route::post('/payments/{payment}/xendit-sync', [XenditController::class, 'sync'])->middleware(['permission:payments,view', 'throttle:30,1'])->name('payments.xendit-sync');

        // Reviews & Feedback Moderation
        Route::get('/reviews', [WebReviewController::class, 'index'])->middleware('permission:reviews,view')->name('reviews.index');
        Route::put('/reviews/{review}/block-comment', [WebReviewController::class, 'blockComment'])->middleware('permission:reviews,block_comment')->name('reviews.block-comment');
        Route::put('/reviews/{review}/unblock-comment', [WebReviewController::class, 'unblockComment'])->middleware('permission:reviews,block_comment')->name('reviews.unblock-comment');
        Route::put('/reviews/{review}/approve', [WebReviewController::class, 'approve'])->middleware('permission:reviews,approve')->name('reviews.approve');
        Route::put('/reviews/{review}/reject', [WebReviewController::class, 'reject'])->middleware('permission:reviews,reject')->name('reviews.reject');

        // Accommodations management
        Route::get('/accommodations', [WebAccommodationController::class, 'index'])->middleware('permission:accommodations,view')->name('accommodations.index');
        Route::get('/accommodations/cottages', [WebAccommodationController::class, 'cottages'])->middleware('permission:accommodations,view')->name('accommodations.cottages');
        Route::post('/accommodations', [WebAccommodationController::class, 'store'])->middleware('permission:accommodations,create')->name('accommodations.store');
        Route::put('/accommodations/{accommodation}', [WebAccommodationController::class, 'update'])->middleware('permission:accommodations,edit')->name('accommodations.update');
        Route::delete('/accommodations/{accommodation}', [WebAccommodationController::class, 'destroy'])->middleware('permission:accommodations,delete')->name('accommodations.destroy');
        Route::get('/accommodations/{accommodation}/schedule', [WebAccommodationController::class, 'schedule'])->middleware('permission:accommodations,view')->name('accommodations.schedule');
        Route::post('/accommodations/{accommodation}/toggle-availability', [WebAccommodationController::class, 'toggleAvailability'])->middleware('permission:accommodations,toggle_availability')->name('accommodations.toggle-availability');

        Route::get('/reports', [WebReportController::class, 'index'])->middleware('permission:reports,view')->name('reports.index');
        Route::get('/reports/export-pdf', [WebReportController::class, 'exportPdf'])->middleware('permission:reports,export')->name('reports.export-pdf');
        Route::get('/reports/export-excel', [WebReportController::class, 'exportExcel'])->middleware('permission:reports,export')->name('reports.export-excel');

        // Housekeeping Management
        Route::prefix('housekeeping')->name('housekeeping.')->middleware('permission:housekeeping,view')->group(function () {
            Route::get('/', [WebHousekeepingController::class, 'index'])->name('index');
            Route::get('/map.json', [WebHousekeepingController::class, 'mapJson'])->name('map');
            Route::post('/requests', [WebHousekeepingController::class, 'storeRequest'])->middleware('role:admin')->name('requests.store');
            Route::post('/requests/{housekeepingRequest}/status', [WebHousekeepingController::class, 'updateRequestStatus'])->name('requests.status');
            Route::post('/tasks', [WebHousekeepingController::class, 'storeTask'])->middleware('role:admin')->name('tasks.store');
            Route::post('/tasks/{task}/assign', [WebHousekeepingController::class, 'assign'])->middleware('role:admin')->name('tasks.assign');
            Route::post('/tasks/{task}/status', [WebHousekeepingController::class, 'updateStatus'])->name('tasks.status');
            Route::post('/tasks/{task}/inspect', [WebHousekeepingController::class, 'inspect'])->middleware('permission:housekeeping,inspect')->name('tasks.inspect');
        });

        Route::get('/chatbot', [WebChatbotController::class, 'index'])->middleware('permission:chatbot,view')->name('chatbot.index');
        Route::post('/chatbot/settings', [WebChatbotController::class, 'updateSettings'])->middleware('permission:chatbot,manage')->name('chatbot.settings.update');
        Route::delete('/chatbot/logs', [WebChatbotController::class, 'clearLogs'])->middleware('permission:chatbot,manage')->name('chatbot.logs.clear');
        Route::delete('/chatbot/logs/{log}', [WebChatbotController::class, 'destroyLog'])->middleware('permission:chatbot,manage')->name('chatbot.logs.destroy');
        Route::delete('/chatbot/conversations/{conversation}', [WebChatbotController::class, 'destroyConversation'])->middleware('permission:chatbot,manage')->name('chatbot.conversations.destroy');
        Route::post('/chatbot/intents', [WebChatbotController::class, 'store'])->middleware('permission:chatbot,manage')->name('chatbot.intents.store');
        Route::put('/chatbot/intents/{intent}', [WebChatbotController::class, 'update'])->middleware('permission:chatbot,manage')->name('chatbot.intents.update');
        Route::delete('/chatbot/intents/{intent}', [WebChatbotController::class, 'destroy'])->middleware('permission:chatbot,manage')->name('chatbot.intents.destroy');

        // Activities (staff with activities module; admin via universal access)
        Route::get('/activities-manage', [WebActivityController::class, 'index'])->middleware('permission:activities,view')->name('activities.manage');
        Route::post('/activities-manage', [WebActivityController::class, 'store'])->middleware('permission:activities,manage')->name('activities.store');
        Route::put('/activities-manage', [WebActivityController::class, 'updateWithoutId'])->middleware('permission:activities,manage');
        Route::put('/activities-manage/{activity}', [WebActivityController::class, 'update'])->middleware('permission:activities,manage')->name('activities.update');
        Route::get('/activities-manage/{activity}/schedule', [WebActivityController::class, 'schedule'])->middleware('permission:activities,view')->name('activities.schedule');
        Route::post('/activities-manage/{activity}/toggle-availability', [WebActivityController::class, 'toggleAvailability'])->middleware('permission:activities,manage')->name('activities.toggle-availability');
        Route::delete('/activities-manage/{activity}', [WebActivityController::class, 'destroy'])->middleware('permission:activities,manage')->name('activities.destroy');

        // 360° Virtual Tour (staff with tour module; admin via universal access)
        Route::get('/tour-manage', [WebTourController::class, 'index'])->middleware('permission:tour,view')->name('tour.manage');
        Route::post('/tour-manage', [WebTourController::class, 'store'])->middleware('permission:tour,manage')->name('tour.manage.store');
        Route::put('/tour-manage/{asset}', [WebTourController::class, 'update'])->middleware('permission:tour,manage')->name('tour.manage.update');
        Route::delete('/tour-manage/{asset}', [WebTourController::class, 'destroy'])->middleware('permission:tour,manage')->name('tour.manage.destroy');
    });

    // Admin-only System Admin routes
    Route::middleware('role:admin')->group(function () {
        // Staff Management & RBAC Permissions
        Route::get('/staff-management', [WebStaffManagementController::class, 'staffIndex'])->name('tasks.staff');
        Route::post('/staff-management', [WebStaffManagementController::class, 'staffStore'])->name('tasks.staff.store');
        Route::put('/staff-management/{user}/permissions', [WebStaffManagementController::class, 'updatePermissions'])->name('tasks.staff.permissions');
        Route::patch('/staff-management/{user}/account-status', [WebStaffManagementController::class, 'updateAccountStatus'])->name('tasks.staff.account-status');
        Route::post('/staff-management/{user}/reset-password', [WebStaffManagementController::class, 'resetStaffPassword'])->name('tasks.staff.reset-password');
        Route::patch('/staff-management/{user}/duty-status', [WebStaffManagementController::class, 'updateStaffDuty'])->name('tasks.staff.duty');
        Route::get('/staff-roster', fn() => redirect()->route('tasks.staff'));

        // User Accounts in System Settings
        Route::get('/users', fn() => redirect()->route('maintenance.section', 'accounts'))->name('users.index');
        Route::get('/users/create', fn() => redirect()->route('maintenance.section', ['section' => 'accounts', 'action' => 'create']))->name('users.create');
        Route::patch('/users/{user}/toggle-status', [WebUserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('/users/{user}/reset-password', [WebUserController::class, 'adminResetPassword'])->name('users.reset-password');
        Route::post('/users/{id}/restore', [WebUserController::class, 'restore'])->whereNumber('id')->name('users.restore');
        Route::resource('users', WebUserController::class)->except(['index', 'create']);

        Route::get('/gallery-manage', [WebGalleryController::class, 'index'])->name('gallery.manage');
        Route::post('/gallery-manage', [WebGalleryController::class, 'store'])->name('gallery.store');
        Route::put('/gallery-manage/{photo}', [WebGalleryController::class, 'update'])->name('gallery.update');
        Route::patch('/gallery-manage/{photo}/move', [WebGalleryController::class, 'move'])->name('gallery.move');
        Route::delete('/gallery-manage/{photo}', [WebGalleryController::class, 'destroy'])->name('gallery.destroy');

        Route::get('/file-maintenance', [WebFileMaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('/file-maintenance/payments/install', [WebFileMaintenanceController::class, 'installPayments'])->name('maintenance.payments.install');
        Route::post('/file-maintenance/policies/settings', [WebFileMaintenanceController::class, 'savePolicySettings'])->name('maintenance.policies.settings');
        Route::post('/file-maintenance/downpayment/save', [WebFileMaintenanceController::class, 'saveDownpayment'])->name('maintenance.downpayment.save');
        Route::post('/file-maintenance/downpayment/reset', [WebFileMaintenanceController::class, 'resetDownpayment'])->name('maintenance.downpayment.reset');
        Route::post('/file-maintenance/terms/save', [WebFileMaintenanceController::class, 'saveTerms'])->name('maintenance.terms.save');
        Route::post('/file-maintenance/terms/reset', [WebFileMaintenanceController::class, 'resetTerms'])->name('maintenance.terms.reset');
        Route::post('/file-maintenance/payments/xendit-test', [XenditController::class, 'test'])->middleware('throttle:10,1')->name('maintenance.xendit.test');
        Route::get('/file-maintenance/housekeeping', [WebHousekeepingController::class, 'assignBoard'])
            ->middleware('role:admin')
            ->name('maintenance.housekeeping');
        Route::get('/file-maintenance/{section}', [WebFileMaintenanceController::class, 'section'])->name('maintenance.section');
        Route::post('/file-maintenance/{section}', [WebFileMaintenanceController::class, 'store'])->name('maintenance.store');
        Route::put('/file-maintenance/{section}/{id}', [WebFileMaintenanceController::class, 'update'])->name('maintenance.update');
        Route::delete('/file-maintenance/{section}/{id}', [WebFileMaintenanceController::class, 'destroy'])->name('maintenance.destroy');

        Route::get('/utilities', [WebSettingsController::class, 'utilities'])->name('utilities.index');
        Route::get('/settings', [WebSettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [WebSettingsController::class, 'update'])->name('settings.save');
        Route::put('/settings/tax', [\App\Http\Controllers\WebTaxSettingsController::class, 'update'])->name('settings.tax.save');
        Route::post('/settings/chatbot', [WebSettingsController::class, 'updateChatbot'])->name('settings.chatbot.save');
        Route::post('/settings/chatbot/test-connection', [WebSettingsController::class, 'testAiConnection'])->name('settings.chatbot.test');
    });

    // Guest pages an admin or staff member can open to preview the virtual tour.
    Route::middleware('role:tourist,admin,staff')->prefix('tourist')->name('tourist.')->group(function () {
        Route::get('/dashboard', [WebTouristPortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/accommodations', [WebAccommodationController::class, 'guestIndex'])->name('accommodations');
        Route::get('/accommodations/{unit}', [WebAccommodationController::class, 'guestDetail'])->name('accommodations.detail');
        Route::get('/accommodations/{unit}/check-availability', [WebTouristPortalController::class, 'checkAvailability'])->name('accommodations.check-availability');
    });

    // Dashboard - Tourist
    Route::middleware('role:tourist')->prefix('tourist')->name('tourist.')->group(function () {
        // My Bookings
        Route::get('/bookings', [WebTouristPortalController::class, 'bookings'])->name('bookings');
        Route::post('/bookings', [WebTouristPortalController::class, 'storeBooking'])->name('bookings.store');
        Route::post('/bookings/special-resort', [WebTouristPortalController::class, 'storeSpecialResortBooking'])->name('bookings.special-resort');
        Route::get('/bookings/{booking}/receipt', [WebTouristPortalController::class, 'bookingReceipt'])->name('bookings.receipt');
        Route::get('/bookings/{booking}/receipt/pdf', [WebTouristPortalController::class, 'bookingReceiptPdf'])->name('bookings.receipt.pdf');
        Route::post('/bookings/{booking}/refund', \App\Http\Controllers\BookingOverpaymentController::class)->name('bookings.refund');
        Route::get('/bookings/{booking}/actions', \App\Http\Controllers\BookingActionsController::class)->name('bookings.actions');
        Route::post('/bookings/{booking}/modify/preview', [\App\Http\Controllers\BookingChangeController::class, 'preview'])->middleware('throttle:30,1')->name('bookings.modify.preview');
        Route::post('/bookings/{booking}/modify', [WebTouristPortalController::class, 'modifyBooking'])->name('bookings.modify');
        Route::get('/bookings/{booking}/modify-payment', [WebTouristPortalController::class, 'modifyPayment'])->name('bookings.modify-payment');
        Route::post('/bookings/{booking}/modify-payment', [WebTouristPortalController::class, 'confirmModifyPayment'])->middleware('throttle:30,1')->name('bookings.modify-payment.confirm');
        Route::post('/bookings/{booking}/extend/preview', [WebTouristPortalController::class, 'previewExtension'])->middleware('throttle:30,1')->name('bookings.extend.preview');
        Route::post('/bookings/{booking}/extend', [WebTouristPortalController::class, 'storeExtension'])->name('bookings.extend');
        Route::post('/extensions/{extension}/cancel', [WebTouristPortalController::class, 'cancelExtension'])->name('extensions.cancel');
        Route::post('/bookings/{booking}/schedule/preview', [WebTouristPortalController::class, 'previewScheduleRequest'])->middleware('throttle:30,1')->name('bookings.schedule.preview');
        Route::post('/bookings/{booking}/schedule', [WebTouristPortalController::class, 'storeScheduleRequest'])->name('bookings.schedule');
        Route::post('/schedule-requests/{scheduleRequest}/cancel', [WebTouristPortalController::class, 'cancelScheduleRequest'])->name('schedule-requests.cancel');
        Route::post('/bookings/{booking}/cancel', [WebTouristPortalController::class, 'cancelBooking'])->name('bookings.cancel');
        Route::post('/bookings/{booking}/housekeeping', [WebTouristPortalController::class, 'storeHousekeepingRequest'])
            ->middleware('throttle:20,1')
            ->name('bookings.housekeeping');

        // Payments
        Route::get('/payments/{payment}/checkout', [WebTouristPortalController::class, 'checkoutPayment'])->name('payments.checkout');
        Route::post('/payments/{payment}/checkout', [WebTouristPortalController::class, 'chooseCheckoutPayment'])->middleware('throttle:30,1')->name('payments.checkout.choose');
        Route::get('/payments/{payment}/send', [WebTouristPortalController::class, 'sendPayment'])->name('payments.send');
        Route::get('/payments/{payment}/gcash-status', [LocalGcashController::class, 'status'])->name('payments.gcash-status');
        Route::post('/payments/{payment}/upload-proof', [WebTouristPortalController::class, 'uploadPaymentProof'])->name('payments.upload-proof');
        Route::get('/payments/{payment}/pay-online', [WebTouristPortalController::class, 'payOnline'])->middleware('throttle:20,1')->name('payments.pay-online');
        Route::get('/payments/{payment}/xendit-return', [WebTouristPortalController::class, 'xenditReturn'])->name('payments.xendit-return');
        Route::get('/payments/{payment}/gcash', [PracticeGcashController::class, 'show'])->name('payments.gcash');
        Route::post('/payments/{payment}/gcash/number', [PracticeGcashController::class, 'number'])->middleware('throttle:20,1')->name('payments.gcash.number');
        Route::post('/payments/{payment}/gcash/pin', [PracticeGcashController::class, 'pin'])->middleware('throttle:10,1')->name('payments.gcash.pin');
        Route::post('/payments/{payment}/gcash/pay', [PracticeGcashController::class, 'pay'])->middleware('throttle:6,1')->name('payments.gcash.pay');
        Route::post('/payments/{payment}/gcash/reset', [PracticeGcashController::class, 'reset'])->name('payments.gcash.reset');

        // Reviews
        Route::get('/reviews', [WebTouristPortalController::class, 'reviews'])->name('reviews');
        Route::post('/reviews', [WebTouristPortalController::class, 'storeReview'])->name('reviews.store');
    });
});

