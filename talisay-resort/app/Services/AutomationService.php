<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CapacitySchedule;
use App\Models\ChatbotLog;
use App\Models\NotificationModel;
use App\Models\PaymentMethod;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Jobs that keep reservations moving without anyone at the desk. Each job
 * reads its limits from System Settings and is safe to run repeatedly.
 */
class AutomationService
{
    /** Minutes after the check-out time before a checked-in stay is closed automatically. */
    public const CHECKOUT_GRACE_MINUTES = 60;

    /** Hours after check-out before a stay is marked completed. */
    public const COMPLETE_AFTER_HOURS = 24;

    public function __construct(private BookingService $bookings)
    {
    }

    /** @return array<string, int> */
    public function runFrequent(): array
    {
        $expiration = app(ExpirationService::class)->processDue();

        return [
            'xendit_checked' => $this->syncXenditPayments(),
            'released_unpaid' => $expiration['bookings'],
            'extensions_expired' => $expiration['extensions'],
            'expiration_reminders' => $expiration['reminders'],
            'holds_released' => $expiration['holds_released'],
            'no_shows' => $this->handleNoShows(),
            'checked_out' => $this->autoCheckOut(),
            'completed' => $this->autoComplete(),
        ];
    }

    /** @return array<string, int> */
    public function runHourly(): array
    {
        return [
            'arrival_reminders'         => $this->sendArrivalReminders(),
            'upgrade_balance_reminders' => $this->sendUpgradeBalanceReminders(),
        ];
    }

    /**
     * Pre-arrival reminder for upgraded bookings that still have a remaining balance due.
     */
    public function sendUpgradeBalanceReminders(): int
    {
        $sent = 0;
        $today = now('Asia/Manila')->startOfDay();
        $horizon = $today->copy()->addDays(2)->toDateString();

        $bookings = Booking::with(['payment', 'accommodationUnit'])
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_PAID])
            ->whereNotNull('modified_at')
            ->whereNull('upgrade_balance_notified_at')
            ->whereDate('check_in_date', '>=', $today->toDateString())
            ->whereDate('check_in_date', '<=', $horizon)
            ->get();

        foreach ($bookings as $booking) {
            $balance = $booking->balanceDue();
            if ($balance <= 0) {
                continue;
            }
            $this->tellGuest(
                $booking,
                'Remaining Balance Reminder for Your Upgraded Stay',
                "Your arrival for upgraded booking {$booking->reference_no} (" . ($booking->accommodationUnit->unit_number ?? 'Unit') . ', check-in ' . $booking->checkInDate()->format('m/d/Y') . ') is approaching. Remaining balance due: ₱' . number_format($balance, 2) . '.'
            );
            $booking->update(['upgrade_balance_notified_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    /** @return array<string, int> */
    public function runDaily(): array
    {
        return $this->pruneOldData() + ['capacity_days' => $this->recountCapacity()];
    }

    /**
     * Run whatever is due, at most every 5 minutes / hour / day. Lets the
     * resort stay automatic even when no scheduler process is running.
     */
    /**
     * While a staff page is open and refreshing itself, check Xendit more often than
     * the five-minute run, so a guest's online payment shows up within seconds.
     */
    public function syncPaymentsForLivePages(): void
    {
        if (! Cache::add('automation:live-payments', now()->toIso8601String(), 20)) {
            return;
        }
        try {
            $this->syncXenditPayments();
        } catch (\Throwable $e) {
            Log::warning('Live payment check failed: ' . $e->getMessage());
        }
    }

    public function runIfDue(): void
    {
        foreach (['frequent' => 300, 'hourly' => 3600, 'daily' => 86400] as $group => $seconds) {
            if (! Cache::add("automation:{$group}", now()->toIso8601String(), $seconds)) {
                continue;
            }
            try {
                $method = 'run' . ucfirst($group);
                $this->{$method}();
            } catch (\Throwable $e) {
                Log::warning("Automation ({$group}) failed: " . $e->getMessage());
            }
        }
    }

    /**
     * Online bookings / extension holds that still need payment after the
     * configured deadline are expired so rooms go back on sale. Cash-on-arrival
     * stays open; payment gateways are re-checked first.
     */
    public function releaseUnpaidHolds(): int
    {
        return (int) app(ExpirationService::class)->expireDueBookings();
    }

    /**
     * Asks Xendit about online payments still marked pending, in case its
     * callback could not reach this site (for example, a changed tunnel address).
     */
    public function syncXenditPayments(): int
    {
        $xendit = app(XenditService::class);
        if (! $xendit->configured()) {
            return 0;
        }

        $payments = \App\Models\Payment::query()
            ->where('status', 'pending')
            ->where(fn ($query) => $query->where('metadata', 'like', '%"session_id"%')->orWhere('metadata', 'like', '%"payment_request_id"%'))
            ->where('created_at', '>=', now()->subDays(3))
            ->latest('id')->limit(25)->get();

        $confirmed = 0;
        foreach ($payments as $payment) {
            if ($xendit->syncQuietly($payment)->status === 'success') {
                $confirmed++;
            }
        }

        return $confirmed;
    }

    /**
     * After check-in time plus the configured grace period, any booking whose
     * guest has neither checked in nor checked out is automatically marked as No-show.
     */
    public function handleNoShows(): int
    {
        $grace = BookingRules::noShowGraceMinutes();
        if ($grace === 0) {
            return 0;
        }

        $marked = 0;
        $bookings = Booking::with('payment')
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_PAID])
            ->where('booking_type', 'regular')
            ->whereDate('check_in_date', '<=', today())
            ->get();

        $xendit = app(XenditService::class);
        foreach ($bookings as $booking) {
            $arrival = $booking->arrivalAt();
            if ($booking->created_at && $booking->created_at->gt($arrival) && $booking->created_at->lt($booking->departureAt())) {
                $arrival = $booking->created_at->copy();
            }
            $effectiveGrace = $booking->isHourly() ? min($grace, 60) : $grace;
            $deadline = $arrival->copy()->addMinutes($effectiveGrace);
            if (now()->lt($deadline)) {
                continue;
            }

            if ($booking->payment && $booking->payment->status === 'pending' && $xendit->isXenditPayment($booking->payment)) {
                $xendit->syncQuietly($booking->payment);
                $booking->refresh();
            }

            $reason = "No-show: guest did not check in by " . $deadline->format('m/d/Y g:i A') . '.';
            if ($this->safely(fn () => $this->bookings->markNoShow($booking, $reason, 'booking_auto_no_show'))) {
                $marked++;
                $this->tellGuest(
                    $booking,
                    'Reservation Marked as No-Show',
                    "Your reservation {$booking->reference_no} was marked as No-show because no check-in was recorded by " . $deadline->format('g:i A') . '. Contact the resort if this is a mistake.'
                );
                NotificationModel::notifyAdminsAndStaff(
                    'booking',
                    'Booking Marked as No-Show',
                    "{$booking->reference_no} ({$booking->guest_name}) was automatically marked as No-show after the check-in deadline (" . $deadline->format('g:i A') . ') passed.',
                    ['booking_id' => $booking->id]
                );
            }
        }

        return $marked;
    }

    /** A checked-in stay is closed once its check-out time has passed. */
    public function autoCheckOut(): int
    {
        $count = 0;
        $bookings = Booking::where('status', Booking::STATUS_CHECKED_IN)
            ->whereDate('check_in_date', '<=', today())
            ->get();

        foreach ($bookings as $booking) {
            if (now()->lt($booking->departureAt()->addMinutes(self::CHECKOUT_GRACE_MINUTES))) {
                continue;
            }
            if ($this->safely(fn () => $this->bookings->changeStatus($booking, Booking::STATUS_CHECKED_OUT, ['audit_action' => 'booking_auto_checked_out']))) {
                $count++;
                NotificationModel::notifyAdminsAndStaff('booking', 'Guest Checked Out Automatically', "{$booking->reference_no} was checked out because its check-out time passed. Collect any balance still due.", ['booking_id' => $booking->id]);
            }
        }

        return $count;
    }

    /** Checked-out stays become completed a day later, which opens reviews and closes the record. */
    public function autoComplete(): int
    {
        $count = 0;
        $bookings = Booking::where('status', Booking::STATUS_CHECKED_OUT)
            ->whereDate('check_in_date', '<=', today())
            ->get();

        foreach ($bookings as $booking) {
            if (now()->lt($booking->departureAt()->addHours(self::COMPLETE_AFTER_HOURS))) {
                continue;
            }
            if ($this->safely(fn () => $this->bookings->changeStatus($booking, Booking::STATUS_COMPLETED, ['audit_action' => 'booking_auto_completed']))) {
                $count++;
                $this->tellGuest($booking, 'Thank You for Staying', "Your stay {$booking->reference_no} is complete. We would love to hear about it in a review.");
            }
        }

        return $count;
    }

    /**
     * Guests arriving within the reminder window get one reminder with the
     * check-in time, and the access instructions once their payment is confirmed.
     */
    public function sendArrivalReminders(): int
    {
        if (! BookingRules::arrivalRemindersEnabled()) {
            return 0;
        }

        $days = BookingRules::arrivalReminderDays();
        $access = BookingRules::accessInstructions();
        $sent = 0;

        $bookings = Booking::with(['accommodationUnit', 'payment'])
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_PAID])
            ->whereNotNull('user_id')
            ->whereDate('check_in_date', '>=', today())
            ->whereDate('check_in_date', '<=', today()->addDays($days))
            ->get();

        foreach ($bookings as $booking) {
            if ($this->alreadyLogged('arrival_reminder_sent', $booking)) {
                continue;
            }

            $where = $booking->isSpecialResort() ? 'the whole resort' : ($booking->accommodationUnit->unit_number ?? 'your room');
            $message = "Your stay at {$where} ({$booking->reference_no}) starts " . ph_date($booking->arrivalAt(), 'F j, Y \a\t g:i A') . '.';
            if ($booking->status === Booking::STATUS_PAID) {
                $message .= $access !== '' ? " Arrival details: {$access}" : ' Show your reference number at the front desk.';
            } else {
                $message .= ' Your payment is not confirmed yet. Please complete it before you arrive.';
            }

            $this->tellGuest($booking, 'Your Stay Is Coming Up', $message);
            AuditLog::log('arrival_reminder_sent', $booking);
            $sent++;
        }

        $sent += app(GuestNotificationService::class)->syncAllActiveGuests();

        return $sent;
    }

    /**
     * Removes old notifications and chatbot conversations. Booking and
     * payment records are kept for the resort's books.
     *
     * @return array{old_notifications: int, old_chat_logs: int}
     */
    public function pruneOldData(): array
    {
        $cutoff = now()->subMonths(BookingRules::retentionMonths());

        return [
            'old_notifications' => NotificationModel::where('created_at', '<', $cutoff)->delete(),
            'old_chat_logs' => ChatbotLog::where('created_at', '<', $cutoff)->delete(),
        ];
    }

    /** Rebuilds visitor counts for every upcoming day that has a count or an active booking. */
    public function recountCapacity(): int
    {
        $from = Carbon::today();
        $dates = CapacitySchedule::whereDate('date', '>=', $from)->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
            ->all();

        Booking::active()->whereDate('check_out_date', '>=', $from)->get()
            ->each(function (Booking $booking) use (&$dates, $from) {
                foreach ($booking->occupiedDates() as $date) {
                    if ($date >= $from->format('Y-m-d')) {
                        $dates[] = $date;
                    }
                }
            });

        $dates = array_values(array_unique($dates));
        foreach ($dates as $date) {
            CapacitySchedule::recalculateForDate($date);
        }

        return count($dates);
    }

    private function hasReference(Booking $booking): bool
    {
        $id = (string) ($booking->payment->transaction_id ?? '');

        return $id !== '' && ! preg_match('/^(TXN|MNL|CASH)-/', $id);
    }

    private function alreadyLogged(string $action, Booking $booking): bool
    {
        return AuditLog::where('action', $action)
            ->where('model_type', Booking::class)
            ->where('model_id', $booking->id)
            ->exists();
    }

    private function tellGuest(Booking $booking, string $title, string $message): void
    {
        if ($booking->user_id) {
            NotificationModel::notifyUser($booking->user_id, 'booking', $title, $message, ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]);
        }
    }

    private function safely(callable $action): bool
    {
        try {
            $action();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Automation step skipped: ' . $e->getMessage());

            return false;
        }
    }
}
