<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\NotificationModel;
use App\Models\Review;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;

/**
 * Generates timely, deduplicated, automatic in-app notifications for guests
 * (e.g., reservation tomorrow, reservation today, reservation starting now,
 * pending payment reminder, remaining balance due, check-out reminder, and
 * post-stay review invitation).
 *
 * Safe to invoke on every guest notification poll/request because it loads
 * existing notification keys in a single query and never sends duplicates.
 */
class GuestNotificationService
{
    public function syncForUser(User $user): int
    {
        if (! $user->isTourist()) {
            return 0;
        }

        $now   = now()->timezone(config('app.timezone'));
        $today = $now->copy()->startOfDay();
        $tomorrow = $today->copy()->addDay();

        $bookings = Booking::with(['accommodationUnit', 'payment'])
            ->where('user_id', $user->id)
            ->whereIn('status', [
                Booking::STATUS_PENDING,
                Booking::STATUS_PAID,
                Booking::STATUS_CHECKED_IN,
                Booking::STATUS_CHECKED_OUT,
                Booking::STATUS_COMPLETED,
            ])
            ->whereDate('check_out_date', '>=', $today->copy()->subDays(14)->toDateString())
            ->whereDate('check_in_date', '<=', $tomorrow->toDateString())
            ->get();

        if ($bookings->isEmpty()) {
            return 0;
        }

        // Load already-sent notification keys for this user in one fast query.
        $existingKeys = NotificationModel::where('user_id', $user->id)
            ->whereNotNull('data')
            ->get(['data'])
            ->map(fn (NotificationModel $n) => is_array($n->data) ? ($n->data['notification_key'] ?? null) : null)
            ->filter()
            ->flip()
            ->all();

        $reviewedBookingIds = Review::where('user_id', $user->id)
            ->whereIn('booking_id', $bookings->pluck('id'))
            ->pluck('booking_id')
            ->flip()
            ->all();

        $access = trim(BookingRules::accessInstructions());
        $sent = 0;

        foreach ($bookings as $booking) {
            $where = $booking->isSpecialResort()
                ? 'Exclusive Full Resort'
                : ($booking->accommodationUnit->unit_number ?? 'your accommodation');
            $ref = $booking->reference_no;
            $checkIn = $booking->checkInDate()->copy()->timezone(config('app.timezone'))->startOfDay();
            $arrivalAt = $booking->arrivalAt()->copy()->timezone(config('app.timezone'));
            $departureAt = $booking->departureAt()->copy()->timezone(config('app.timezone'));
            $payment = $booking->payment;
            $isCash = $payment ? $payment->isCashStyle() : false;

            $baseData = [
                'booking_id' => $booking->id,
                'reference_no' => $ref,
            ];

            // 1. Reservation Tomorrow
            if (in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)
                && $checkIn->isSameDay($tomorrow)) {
                $key = "guest_reminder_tomorrow:{$booking->id}";
                if (! isset($existingKeys[$key])) {
                    $msg = "Reminder: Your reservation for {$where} ({$ref}) is tomorrow, {$arrivalAt->format('m/d/Y')} at {$arrivalAt->format('g:i A')}. Please prepare your booking reference and a valid ID for check-in.";
                    if ($booking->status === Booking::STATUS_PAID && $access !== '') {
                        $msg .= " Arrival details: {$access}";
                    } elseif ($booking->status === Booking::STATUS_PENDING && ! $isCash) {
                        $msg .= ' Please complete your payment before arrival to keep your reservation confirmed.';
                    }

                    $this->dispatch($user->id, 'booking', 'Your reservation is tomorrow', $msg, $baseData + ['notification_key' => $key]);
                    $existingKeys[$key] = true;
                    $sent++;
                }
            }

            // 2. Reservation Today (before arrival time)
            if (in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)
                && $checkIn->isSameDay($today)
                && $now->lt($arrivalAt)) {
                $key = "guest_reminder_today:{$booking->id}";
                if (! isset($existingKeys[$key])) {
                    $msg = "Today is your stay at {$where} ({$ref})! Check-in starts at {$arrivalAt->format('g:i A')} ({$arrivalAt->format('m/d/Y')}). Please present your reference number at the front desk when you arrive.";
                    if ($booking->status === Booking::STATUS_PAID && $access !== '') {
                        $msg .= " Arrival details: {$access}";
                    }

                    $this->dispatch($user->id, 'booking', 'Your reservation is today', $msg, $baseData + ['notification_key' => $key]);
                    $existingKeys[$key] = true;
                    $sent++;
                }
            }

            // 3. Reservation Starting Now (within arrival–departure window, ready for check-in)
            if ($booking->status === Booking::STATUS_PAID
                && $now->gte($arrivalAt)
                && $now->lt($departureAt)) {
                $key = "guest_reservation_now:{$booking->id}";
                if (! isset($existingKeys[$key])) {
                    $msg = "Your reservation for {$where} ({$ref}) is now open for check-in ({$arrivalAt->format('g:i A')}). Welcome to Talisay Beach Resort — please proceed to the front desk with your booking reference.";
                    $this->dispatch($user->id, 'booking', 'Your reservation is starting now', $msg, $baseData + ['notification_key' => $key]);
                    $existingKeys[$key] = true;
                    $sent++;
                }
            }

            // 4. Pending Online Payment Reminder (hold expiring within 2 hours, or check-in is today/tomorrow)
            if ($booking->status === Booking::STATUS_PENDING && $payment && ! $isCash && $payment->status === 'pending') {
                $holdSoon = $booking->hold_expires_at instanceof Carbon
                    && $booking->hold_expires_at->gt($now)
                    && $booking->hold_expires_at->lte($now->copy()->addHours(2));
                $arrivingSoon = $checkIn->isSameDay($today) || $checkIn->isSameDay($tomorrow);

                if ($holdSoon || $arrivingSoon) {
                    $key = "guest_payment_reminder:{$booking->id}";
                    if (! isset($existingKeys[$key])) {
                        $dueAmt = number_format((float) $payment->amount, 2);
                        $deadline = $booking->hold_expires_at
                            ? $booking->hold_expires_at->copy()->timezone(config('app.timezone'))->format('m/d/Y g:i A')
                            : $arrivalAt->format('m/d/Y g:i A');
                        $msg = "Your reservation for {$where} ({$ref}) is still awaiting payment of ₱{$dueAmt}. Please complete it before {$deadline} so your slot stays reserved.";
                        $this->dispatch(
                            $user->id,
                            'payment',
                            'Complete your payment to keep your reservation',
                            $msg,
                            $baseData + ['payment_id' => $payment->id, 'notification_key' => $key]
                        );
                        $existingKeys[$key] = true;
                        $sent++;
                    }
                }
            }

            // 5. Remaining Balance Reminder (downpayment or cash on arrival, on check-in day or day before)
            if (in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)
                && ($checkIn->isSameDay($today) || $checkIn->isSameDay($tomorrow))) {
                $balanceDue = $booking->balanceDue();
                $isDownOrCash = $isCash || (($payment?->metadata['payment_plan'] ?? null) === 'down');
                if ($balanceDue > 0 && $isDownOrCash) {
                    $key = "guest_balance_reminder:{$booking->id}";
                    if (! isset($existingKeys[$key])) {
                        $balFmt = number_format($balanceDue, 2);
                        $msg = "Friendly reminder: Your remaining balance for {$where} ({$ref}) is ₱{$balFmt}, payable at the resort front desk upon check-in.";
                        $this->dispatch($user->id, 'payment', 'Remaining balance due at check-in', $msg, $baseData + ['notification_key' => $key]);
                        $existingKeys[$key] = true;
                        $sent++;
                    }
                }
            }

            // 6. Check-out Reminder (within 3 hours before departure while checked in)
            if ($booking->status === Booking::STATUS_CHECKED_IN
                && $now->lt($departureAt)
                && $now->gte($departureAt->copy()->subHours(3))) {
                $key = "guest_checkout_reminder:{$booking->id}";
                if (! isset($existingKeys[$key])) {
                    $msg = "Your stay at {$where} ({$ref}) concludes today at {$departureAt->format('g:i A')}. Please prepare for check-out and let the front desk know if you would like to extend your stay.";
                    $this->dispatch($user->id, 'booking', 'Check-out reminder', $msg, $baseData + ['notification_key' => $key]);
                    $existingKeys[$key] = true;
                    $sent++;
                }
            }

            // 7. Post-Stay Review Invitation
            if (in_array($booking->status, [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true)
                && ! isset($reviewedBookingIds[$booking->id])) {
                $key = "guest_review_invite:{$booking->id}";
                if (! isset($existingKeys[$key])) {
                    $msg = "Thank you for staying at {$where} ({$ref})! How was your experience at Talisay Beach Resort? Tap here to leave a quick review.";
                    $this->dispatch($user->id, 'review', 'How was your stay at Talisay Beach Resort?', $msg, $baseData + ['notification_key' => $key]);
                    $existingKeys[$key] = true;
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * Batch-sync automatic notifications for all guests with recent or upcoming stays
     * (used by the scheduler / AutomationService).
     */
    public function syncAllActiveGuests(): int
    {
        $today = now()->timezone(config('app.timezone'))->startOfDay();
        $userIds = Booking::query()
            ->whereNotNull('user_id')
            ->whereIn('status', [
                Booking::STATUS_PENDING,
                Booking::STATUS_PAID,
                Booking::STATUS_CHECKED_IN,
                Booking::STATUS_CHECKED_OUT,
                Booking::STATUS_COMPLETED,
            ])
            ->whereDate('check_out_date', '>=', $today->copy()->subDays(14)->toDateString())
            ->whereDate('check_in_date', '<=', $today->copy()->addDay()->toDateString())
            ->distinct()
            ->pluck('user_id');

        $total = 0;
        foreach (User::whereIn('id', $userIds)->where('role', 'tourist')->get() as $guest) {
            $total += $this->syncForUser($guest);
        }

        return $total;
    }

    private function dispatch(int $userId, string $type, string $title, string $message, array $data): void
    {
        NotificationModel::notifyUser($userId, $type, $title, $message, $data);
    }
}
