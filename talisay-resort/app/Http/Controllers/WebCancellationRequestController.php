<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidBookingTransitionException;
use App\Models\Booking;
use App\Models\CancellationRequest;
use App\Services\CancellationRequestService;
use Illuminate\Http\Request;

class WebCancellationRequestController extends Controller
{
    public function approve(Request $request, Booking $booking, CancellationRequest $cancellationRequest, CancellationRequestService $service)
    {
        return $this->decide($request, $booking, $cancellationRequest, $service, true);
    }

    public function decline(Request $request, Booking $booking, CancellationRequest $cancellationRequest, CancellationRequestService $service)
    {
        return $this->decide($request, $booking, $cancellationRequest, $service, false);
    }

    private function decide(Request $request, Booking $booking, CancellationRequest $cancellationRequest, CancellationRequestService $service, bool $approve)
    {
        $data = $request->validate(['reason' => [$approve ? 'nullable' : 'required', 'string', 'max:500']]);
        try {
            $decision = $service->decide($booking, $cancellationRequest, $request->user(), $approve, $data['reason'] ?? null);
        } catch (InvalidBookingTransitionException $e) {
            return $request->expectsJson()
                ? response()->json(['code' => 'action_unavailable', 'message' => $e->getMessage()], 409)
                : back()->withErrors(['cancellation_request' => $e->getMessage()]);
        }

        return $request->expectsJson()
            ? response()->json(['cancellation_request' => $decision->payload()])
            : back()->with('success', $approve ? 'Cancellation approved.' : 'Cancellation declined.');
    }
}
