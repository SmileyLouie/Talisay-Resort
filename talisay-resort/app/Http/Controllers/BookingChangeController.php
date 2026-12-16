<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingQuoteConflictException;
use App\Models\Booking;
use App\Services\BookingChangeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingChangeController extends Controller
{
    public function preview(Request $request, Booking $booking, BookingChangeService $changes)
    {
        Gate::authorize('modify', $booking);
        $data = $this->validateSelection($request);

        try {
            return response()->json($changes->preview($booking, $request->user(), $data));
        } catch (BookingQuoteConflictException $e) {
            return response()->json(['code' => $e->errorCode, 'message' => $e->getMessage()], 409);
        }
    }

    public function commit(Request $request, Booking $booking, BookingChangeService $changes)
    {
        Gate::authorize('modify', $booking);
        $data = $this->validateSelection($request);
        $token = $request->validate(['quote_token' => 'required|string|size:64'])['quote_token'];
        $key = $request->header('Idempotency-Key') ?? $request->input('idempotency_key') ?? $token;
        if (! is_string($key) || ! preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Enter a valid confirmation key.']);
        }

        try {
            $result = $changes->commit($booking, $request->user(), $token, $key, $data);
        } catch (BookingQuoteConflictException $e) {
            $failure = ['code' => $e->errorCode, 'message' => $e->getMessage()];
            if ($e->errorCode === 'stale_quote') {
                try {
                    $failure['quote'] = $changes->preview($booking->fresh(), $request->user(), $data);
                } catch (BookingQuoteConflictException|ValidationException) {
                    // The new selection may no longer have a valid quote.
                }
            }

            return $request->expectsJson()
                ? response()->json($failure, 409)
                : back()->withInput()->withErrors(['quote_token' => $e->getMessage()])->with('quote', $failure['quote'] ?? null);
        }

        if ($request->expectsJson()) {
            return response()->json($result, $result['status'] === 'awaiting_payment' ? 202 : 200);
        }

        return $result['status'] === 'awaiting_payment'
            ? redirect($result['checkout_url'])->with('success', $result['message'])
            : redirect()->route('tourist.bookings')->with('success', $result['message']);
    }

    private function validateSelection(Request $request): array
    {
        return $request->validate([
            'new_accommodation_unit_id' => 'required_without:accommodations|integer|exists:accommodation_units,id',
            'accommodations' => 'required_with:guest_assignments|array|min:1|max:16',
            'accommodations.*' => 'required|array:booking_id,unit_id',
            'accommodations.*.booking_id' => 'nullable|integer',
            'accommodations.*.unit_id' => 'required|integer|distinct|exists:accommodation_units,id',
            'guest_assignments' => 'required_with:accommodations|prohibits:add_unit_ids,remove_booking_ids|array|max:300',
            'guest_assignments.*' => 'required|array:guest_key,unit_id',
            'guest_assignments.*.guest_key' => ['required', 'string', 'distinct', 'regex:/\A(?:guest:\d+|place:\d+:\d+)\z/'],
            'guest_assignments.*.unit_id' => 'present|nullable|integer|exists:accommodation_units,id',
            'add_unit_ids' => 'sometimes|array|max:8',
            'add_unit_ids.*' => 'required|integer|distinct|exists:accommodation_units,id',
            'remove_booking_ids' => 'sometimes|array|max:8',
            'remove_booking_ids.*' => 'required|integer|distinct',
            'activity_ids' => 'sometimes|array|max:12',
            'activity_ids.*' => 'required|integer|distinct|exists:resort_activities,id',
            'reschedule_check_in' => 'nullable|required_with:reschedule_check_out|date_format:Y-m-d',
            'reschedule_check_out' => 'nullable|required_with:reschedule_check_in|date_format:Y-m-d|after:reschedule_check_in',
        ]);
    }
}
