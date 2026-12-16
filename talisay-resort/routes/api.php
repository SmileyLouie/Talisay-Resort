<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\ChatbotIntentController;
use App\Http\Controllers\Api\HousekeepingController;
use App\Http\Controllers\Api\MobileClientController;
use App\Http\Controllers\Api\MobileIntegrationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SystemSettingController;
use App\Http\Controllers\Api\TourAssetController;
use App\Http\Controllers\SocialAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| Browser widgets call these with the web session (Sanctum stateful) and a
| CSRF token; mobile/third-party clients use Bearer tokens.
*/

// Public chatbot (web session used only to detect the visitor's role)
Route::prefix('chatbot')->middleware(['web', 'throttle:chatbot'])->group(function () {
    Route::post('/message', [ChatbotController::class, 'message']);
    Route::get('/context', [ChatbotController::class, 'context']);
    Route::get('/conversations', [ChatbotController::class, 'conversations']);
    Route::post('/conversations', [ChatbotController::class, 'storeConversation']);
    Route::get('/conversations/{id}', [ChatbotController::class, 'showConversation'])->whereNumber('id');
    Route::patch('/conversations/{id}', [ChatbotController::class, 'updateConversation'])->whereNumber('id');
    Route::delete('/conversations/{id}', [ChatbotController::class, 'destroyConversation'])->whereNumber('id');
});

// Guest mobile app. Development builds call these with a hardcoded local base URL.
Route::prefix('mobile')->middleware('throttle:30,1')->group(function () {
    Route::post('/register', [MobileClientController::class, 'register']);
    Route::post('/register/check', [MobileClientController::class, 'checkSignup'])->withoutMiddleware('throttle:30,1')->middleware('throttle:90,1');
    Route::post('/login', [MobileClientController::class, 'login']);
    Route::post('/staff/login', [MobileClientController::class, 'staffLogin']);
    Route::post('/auth/{provider}/start', [SocialAuthController::class, 'mobileStart'])
        ->where('provider', 'google|facebook');
    Route::get('/auth/social/{attempt}', [SocialAuthController::class, 'mobileStatus'])
        ->whereUuid('attempt');
    Route::get('/site', [MobileClientController::class, 'site']);
    Route::get('/units', [MobileClientController::class, 'units']);
    Route::get('/payment-info', [MobileClientController::class, 'paymentInfo']);
    Route::get('/units/{unit}/availability', [MobileClientController::class, 'stay']);
    // Guest visitors can ask the assistant; conversation history stays signed-in only.
    Route::post('/chat', [ChatbotController::class, 'message']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/chat/conversations', [ChatbotController::class, 'conversations']);
        Route::post('/chat/conversations', [ChatbotController::class, 'storeConversation']);
        Route::get('/chat/conversations/{id}', [ChatbotController::class, 'showConversation'])->whereNumber('id');
        Route::patch('/chat/conversations/{id}', [ChatbotController::class, 'updateConversation'])->whereNumber('id');
        Route::delete('/chat/conversations/{id}', [ChatbotController::class, 'destroyConversation'])->whereNumber('id');
    });
});

// Public, aggregate-only data
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/tour', [TourAssetController::class, 'publicIndex']);
    Route::get('/availability', [BookingController::class, 'availability']);
});

// Authenticated (Sanctum token or stateful web session)
Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:10,1');
    Route::put('/password', [AuthController::class, 'updatePassword'])->middleware('throttle:10,1');
    Route::post('/profile/verify', [AuthController::class, 'verifyChange'])->middleware('throttle:15,1');
    Route::post('/profile/verify/resend', [AuthController::class, 'resendCode'])->middleware('throttle:6,1');
    Route::delete('/profile/verify', [AuthController::class, 'cancelChange']);

    // Bookings — every action is authorised by BookingPolicy
    Route::get('/my-bookings', [BookingController::class, 'myBookings']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::post('/bookings/special-resort', [BookingController::class, 'storeSpecial']);
    Route::post('/bookings/{booking}/refund', \App\Http\Controllers\BookingOverpaymentController::class);
    Route::get('/bookings/{booking}/actions', \App\Http\Controllers\BookingActionsController::class);
    Route::post('/bookings/{booking}/modify/preview', [\App\Http\Controllers\BookingChangeController::class, 'preview'])->middleware('throttle:30,1');
    Route::post('/bookings/{booking}/modify', [BookingController::class, 'modify']);
    Route::get('/bookings/{booking}', [BookingController::class, 'show']);
    Route::patch('/bookings/{booking}/status', [BookingController::class, 'update']);
    Route::get('/bookings/{booking}/cancellation-preview', [BookingController::class, 'previewCancel']);
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    Route::post('/bookings/{booking}/extend/preview', [BookingController::class, 'previewExtension'])->middleware('throttle:30,1');
    Route::post('/bookings/{booking}/extend', [BookingController::class, 'storeExtension']);
    Route::get('/bookings/{booking}/extensions', [BookingController::class, 'listExtensions']);
    Route::post('/extensions/{extension}/cancel', [BookingController::class, 'cancelExtension']);
    Route::post('/bookings/{booking}/schedule/preview', [BookingController::class, 'previewScheduleRequest'])->middleware('throttle:30,1');
    Route::post('/bookings/{booking}/schedule', [BookingController::class, 'storeScheduleRequest']);
    Route::get('/bookings/{booking}/schedule-requests', [BookingController::class, 'listScheduleRequests']);
    Route::post('/schedule-requests/{scheduleRequest}/cancel', [BookingController::class, 'cancelScheduleRequest']);
    Route::get('/bookings/{booking}/receipt', [PaymentController::class, 'receipt']);

    // Payments — authorised by PaymentPolicy
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);
    Route::post('/payments/{payment}/upload-proof', [PaymentController::class, 'uploadProof']);
    Route::post('/payments/{payment}/gcash-pay', [PaymentController::class, 'gcashPay']);
    Route::post('/payments/{payment}/checkout', [PaymentController::class, 'checkout']);
    Route::get('/payments/{payment}/status', [PaymentController::class, 'status']);

    // Reviews
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::get('/my-reviews', [ReviewController::class, 'myReviews']);

    // Housekeeping — tourist guests (checked-in only enforced in service)
    Route::get('/housekeeping/catalog', [HousekeepingController::class, 'catalog']);
    Route::get('/housekeeping/my-requests', [HousekeepingController::class, 'myRequests']);
    Route::post('/housekeeping/requests', [HousekeepingController::class, 'storeGuestRequest']);

    // Housekeeping — staff / admin mobile
    Route::get('/housekeeping/staff/dashboard', [HousekeepingController::class, 'staffDashboard']);
    Route::get('/housekeeping/staff/map', [HousekeepingController::class, 'staffMap']);
    Route::get('/housekeeping/staff/tasks', [HousekeepingController::class, 'staffTasks']);
    Route::get('/housekeeping/staff/requests', [HousekeepingController::class, 'staffRequests']);
    Route::post('/housekeeping/staff/requests/{housekeepingRequest}/status', [HousekeepingController::class, 'updateStaffRequestStatus']);
    Route::post('/housekeeping/staff/tasks/{task}/status', [HousekeepingController::class, 'updateStaffTask']);

    // Notifications (own only)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/realtime/pulse', [NotificationController::class, 'pulse']);
    Route::put('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::put('/notifications/{id}/read', [NotificationController::class, 'markRead']);
});

// Admin-only API
Route::middleware(['auth:sanctum', 'role:admin', 'throttle:120,1'])->prefix('admin')->group(function () {
    Route::apiResource('chatbot-intents', ChatbotIntentController::class);
    Route::get('/chatbot-logs', [ChatbotIntentController::class, 'logs']);

    Route::apiResource('tour-assets', TourAssetController::class);

    Route::get('/settings', [SystemSettingController::class, 'index']);
    Route::put('/settings', [SystemSettingController::class, 'update']);

    Route::get('/reports/revenue', [ReportController::class, 'revenue']);
    Route::get('/reports/occupancy', [ReportController::class, 'occupancy']);
    Route::get('/reports/accommodations', [ReportController::class, 'popularAccommodations']);
    Route::get('/reports/cancellations', [ReportController::class, 'cancellations']);
    Route::get('/reports/satisfaction', [ReportController::class, 'satisfaction']);

    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});

// Stripe webhook — authenticated by signature, not by session
Route::post('/stripe/webhook', [PaymentController::class, 'webhook']);

// Server-to-server bridge used by Supabase Edge Functions. The mobile app
// does not call these routes and never receives the integration token.
Route::prefix('integration')->middleware(['integration', 'throttle:60,1'])->group(function () {
    Route::post('/clients', [MobileIntegrationController::class, 'upsertClient']);
    Route::post('/bookings', [MobileIntegrationController::class, 'storeBooking']);
    Route::post('/bookings/cancel', [MobileIntegrationController::class, 'cancelBooking']);
    Route::post('/reviews', [MobileIntegrationController::class, 'storeReview']);
    Route::get('/catalog', [MobileIntegrationController::class, 'catalog']);
    Route::post('/recommend', [MobileIntegrationController::class, 'recommend']);
    Route::post('/chat', [MobileIntegrationController::class, 'chat']);
});
