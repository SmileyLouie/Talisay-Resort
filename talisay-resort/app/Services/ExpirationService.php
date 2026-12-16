<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\ExpirationEvent;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ReservationHold;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\XenditService;

/**
 * Expires unpaid temporary holds for bookings and extensions, with payment
 * re-checks, reminders, and idempotent audit records.
 */
class ExpirationService
{
    public function __construct(private BookingService $bookings) {}

    /** @return array{bookings: int, extensions: int, reminders: int, holds_released: int} */
    public function processDue(): array
    {
        if (! BookingRules::autoExpirationEnabled()) {
            return ['bookings' => 0, 'extensions' => 0, 'reminders' => 0, 'holds_released' => 0];
        }

        $reminders = $this->sendPendingReminders();
        $bookings = $this->expireDueBookings();
        $extensions = $this->expireDueExtensions();
        $holds = $this->sweepStaleHolds();

        return [
            'bookings' => $bookings,
            'extensions' => $extensions,
            'reminders' => $reminders,
            'holds_released' => $holds,
        ];
    }

    public function createBookingHold(Booking $booking, ?Carbon $expiresAt = null): ?ReservationHold
    {
        $minutes = BookingRules::temporaryHoldMinutes() ?: BookingRules::bookingPaymentDeadlineMinutes();
        if ($minutes < 1 || ! $booking->accommodation_unit_id) {
            return null;
        }

        $expiresAt ??= now()->addMinutes($minutes);
        $booking->update(['hold_expires_at' => $expiresAt]);

        $hold = ReservationHold::create([
            'booking_id' => $booking->id,
            'extension_id' => null,
            'accommodation_unit_id' => $booking->accommodation_unit_id,
            'hold_type' => ReservationHold::TYPE_BOOKING_PAYMENT,
            'hold_start' => now(),
            'hold_expiration' => $expiresAt,
            'status' => ReservationHold::STATUS_ACTIVE,
        ]);

        NotificationModel::notifyAdminsAndStaff(
            'booking',
            'Temporary accommodation hold created',
            "A {$minutes}-minute hold was placed for {$booking->reference_no} on "
                .($booking->accommodationUnit?->unit_number ?? 'a unit').'.',
            ['booking_id' => $booking->id, 'hold_id' => $hold->id]
        );

        return $hold;
    }

    public function createExtensionHold(BookingExtension $extension): ?ReservationHold
    {
        $isPaymentHold = $extension->status === BookingExtension::STATUS_AWAITING_PAYMENT;
        $minutes = $isPaymentHold
            ? BookingRules::extensionPaymentDeadlineMinutes()
            : BookingRules::extensionApprovalDeadlineMinutes();
        if ($minutes < 1) {
            $minutes = BookingRules::temporaryHoldMinutes();
        }
        if ($minutes < 1) {
            return null;
        }

        $expiresAt = now()->addMinutes($minutes);
        $extension->update(['hold_expires_at' => $expiresAt]);

        $hold = ReservationHold::create([
            'booking_id' => $extension->booking_id,
            'extension_id' => $extension->id,
            'accommodation_unit_id' => $extension->requested_unit_id,
            'hold_type' => $isPaymentHold
                ? ReservationHold::TYPE_EXTENSION_PAYMENT
                : ReservationHold::TYPE_EXTENSION_APPROVAL,
            'hold_start' => now(),
            'hold_expiration' => $expiresAt,
            'status' => ReservationHold::STATUS_ACTIVE,
        ]);

        NotificationModel::notifyAdminsAndStaff(
            'booking',
            'Extension hold created',
            "Extension #{$extension->id} holds "
                .($extension->requestedUnit?->unit_number ?? 'a unit')
                ." until ".$expiresAt->format('g:i A').'.',
            ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id, 'hold_id' => $hold->id]
        );

        return $hold;
    }

    public function convertHoldForExtension(BookingExtension $extension): void
    {
        ReservationHold::query()
            ->where('extension_id', $extension->id)
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->update([
                'status' => ReservationHold::STATUS_CONVERTED,
                'released_at' => now(),
                'release_reason' => 'Extension confirmed',
            ]);
        $extension->update(['hold_expires_at' => null]);
    }

    public function convertHoldForBooking(Booking $booking): void
    {
        ReservationHold::query()
            ->where('booking_id', $booking->id)
            ->whereNull('extension_id')
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->update([
                'status' => ReservationHold::STATUS_CONVERTED,
                'released_at' => now(),
                'release_reason' => 'Booking confirmed/paid',
            ]);
        $booking->update(['hold_expires_at' => null]);
    }

    public function expireDueBookings(): int
    {
        $minutes = BookingRules::bookingPaymentDeadlineMinutes();
        if ($minutes < 1) {
            return 0;
        }

        $grace = BookingRules::expirationGraceMinutes();
        $cutoff = now()->subMinutes($grace);

        $candidates = Booking::with(['payment', 'accommodationUnit'])
            ->where('status', Booking::STATUS_PENDING)
            ->where('booking_type', 'regular')
            ->where('booking_source', '!=', 'manual')
            ->where(function ($q) use ($cutoff, $minutes, $grace) {
                $q->where(function ($inner) use ($cutoff) {
                    $inner->whereNotNull('hold_expires_at')->where('hold_expires_at', '<=', $cutoff);
                })->orWhere(function ($inner) use ($cutoff, $minutes, $grace) {
                    $inner->whereNull('hold_expires_at')
                        ->where('created_at', '<=', $cutoff->copy()->subMinutes(max(0, $minutes - $grace)));
                });
            })
            ->whereHas('payment', fn ($q) => $q->where('status', 'pending')->where('is_cash_on_arrival', false))
            ->get();

        $expired = 0;
        foreach ($candidates as $booking) {
            $payment = $booking->payment;
            if (! $payment || PaymentMethod::isCash($payment->gateway) || PaymentMethod::isCard($payment->gateway)) {
                continue;
            }
            // Only auto-expire online proof / gateway holds (GCash, banks, Xendit, etc.).
            if (! PaymentMethod::isGateway($payment->gateway) && ! PaymentMethod::needsProof($payment->gateway)) {
                continue;
            }
            $changed = false;
            $this->safely(function () use ($booking, &$changed) {
                $fresh = $this->expireBooking($booking);
                $changed = $fresh->status === Booking::STATUS_EXPIRED;
            });
            if ($changed) {
                $expired++;
            }
        }

        if ($expired > 0) {
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Bookings expired',
                "{$expired} pending booking(s) expired and their temporary holds were released."
            );
        }

        return $expired;
    }

    public function expireDueExtensions(): int
    {
        $expired = 0;

        $paymentDeadline = BookingRules::extensionPaymentDeadlineMinutes();
        if ($paymentDeadline > 0) {
            $grace = BookingRules::expirationGraceMinutes();
            $cutoff = now()->subMinutes($grace);
            $rows = BookingExtension::with(['payment', 'booking', 'requestedUnit'])
                ->where('status', BookingExtension::STATUS_AWAITING_PAYMENT)
                ->where(function ($q) use ($cutoff, $paymentDeadline, $grace) {
                    $q->where(function ($inner) use ($cutoff) {
                        $inner->whereNotNull('hold_expires_at')->where('hold_expires_at', '<=', $cutoff);
                    })->orWhere(function ($inner) use ($cutoff, $paymentDeadline, $grace) {
                        $inner->whereNull('hold_expires_at')
                            ->where('created_at', '<=', $cutoff->copy()->subMinutes(max(0, $paymentDeadline - $grace)));
                    });
                })
                ->get();

            foreach ($rows as $extension) {
                $changed = false;
                $this->safely(function () use ($extension, &$changed) {
                    $fresh = $this->expireExtension($extension, 'extension_payment_deadline');
                    $changed = $fresh->status === BookingExtension::STATUS_EXPIRED;
                });
                if ($changed) {
                    $expired++;
                }
            }
        }

        // Unpaid under-review (cash) may expire on approval deadline; paid under-review never auto-expires.
        $approvalDeadline = BookingRules::extensionApprovalDeadlineMinutes();
        if ($approvalDeadline > 0) {
            $grace = BookingRules::expirationGraceMinutes();
            $cutoff = now()->subMinutes($grace);
            $rows = BookingExtension::with(['payment', 'booking', 'requestedUnit'])
                ->whereIn('status', [
                    BookingExtension::STATUS_UNDER_REVIEW,
                    BookingExtension::STATUS_REQUESTED,
                ])
                ->where(function ($q) use ($cutoff, $approvalDeadline, $grace) {
                    $q->where(function ($inner) use ($cutoff) {
                        $inner->whereNotNull('hold_expires_at')->where('hold_expires_at', '<=', $cutoff);
                    })->orWhere(function ($inner) use ($cutoff, $approvalDeadline, $grace) {
                        $inner->whereNull('hold_expires_at')
                            ->where('created_at', '<=', $cutoff->copy()->subMinutes(max(0, $approvalDeadline - $grace)));
                    });
                })
                ->get();

            foreach ($rows as $extension) {
                $payment = $extension->payment;
                if ($payment && $payment->status === 'success') {
                    continue; // TEST 9: paid awaiting approval stays open
                }
                if ($payment && $payment->status === 'pending' && ! PaymentMethod::isCash($payment->gateway)) {
                    continue; // still on payment path
                }
                $changed = false;
                $this->safely(function () use ($extension, &$changed) {
                    $fresh = $this->expireExtension($extension, 'extension_approval_deadline');
                    $changed = $fresh->status === BookingExtension::STATUS_EXPIRED;
                });
                if ($changed) {
                    $expired++;
                }
            }
        }

        if ($expired > 0) {
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Extension requests expired',
                "{$expired} extension request(s) expired and temporary holds were released."
            );
        }

        return $expired;
    }

    public function expireBooking(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== Booking::STATUS_PENDING
                || $booking->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
                return $booking;
            }

            $payment = $booking->payment ? Payment::whereKey($booking->payment->id)->lockForUpdate()->first() : null;
            if ($payment && PaymentMethod::isCash($payment->gateway)) {
                return $booking;
            }
            if ($payment && ! $this->paymentStillUnpaid($payment)) {
                return $booking;
            }

            $deadline = $booking->hold_expires_at ?: $booking->created_at?->copy()->addMinutes(BookingRules::bookingPaymentDeadlineMinutes());
            $reason = 'Expired automatically: required payment was not completed before the temporary hold ended.';

            $booking = $this->bookings->changeStatus($booking, Booking::STATUS_EXPIRED, [
                'reason' => $reason,
                'audit_action' => 'booking_expired_unpaid',
            ]);

            $payment = $booking->payment()->first();
            if ($payment && ! empty($payment->metadata['xendit']['session_id'])) {
                app(XenditService::class)->cancel($payment);
            }

            $hold = $this->releaseHoldsForBooking($booking, $reason);
            $this->recordEvent($booking, null, $hold, 'booking_payment', $deadline, $reason);

            if ($booking->user_id) {
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'booking',
                    'Reservation expired',
                    "Your booking {$booking->reference_no} expired because payment was not completed in time. The temporary accommodation hold has been released.",
                    ['booking_id' => $booking->id]
                );
            }

            return $booking->fresh();
        });
    }

    public function expireExtension(BookingExtension $extension, string $type = 'extension_payment_deadline'): BookingExtension
    {
        return DB::transaction(function () use ($extension, $type) {
            $extension = BookingExtension::whereKey($extension->id)->lockForUpdate()->firstOrFail();
            if (! $extension->isOpen() || $extension->status === BookingExtension::STATUS_EXPIRED) {
                return $extension;
            }

            $payment = $extension->payment ? Payment::whereKey($extension->payment->id)->lockForUpdate()->first() : null;
            if ($payment && $payment->status === 'success') {
                // Paid requests awaiting approval are not expired here.
                if ($extension->status !== BookingExtension::STATUS_AWAITING_PAYMENT) {
                    return $extension;
                }
            }
            if ($payment && $extension->status === BookingExtension::STATUS_AWAITING_PAYMENT && ! $this->paymentStillUnpaid($payment)) {
                return $extension;
            }

            $deadline = $extension->hold_expires_at ?: $extension->created_at?->copy()->addMinutes(
                $type === 'extension_approval_deadline'
                    ? BookingRules::extensionApprovalDeadlineMinutes()
                    : BookingRules::extensionPaymentDeadlineMinutes()
            );
            $reason = 'Expired automatically: the required process was not completed within the allowed time.';

            $extension->update([
                'status' => BookingExtension::STATUS_EXPIRED,
                'hold_expires_at' => null,
                'rejection_reason' => $reason,
            ]);
            if ($payment && $payment->status === 'pending') {
                $payment->update(['status' => 'failed']);
            }

            $hold = $this->releaseHoldsForExtension($extension, $reason);
            $this->recordEvent($extension->booking, $extension, $hold, $type, $deadline, $reason);
            AuditLog::log('booking_extension_expired', $extension);

            if ($extension->user_id) {
                NotificationModel::notifyUser(
                    $extension->user_id,
                    'booking',
                    'Extension request expired',
                    "Your booking extension request has expired because the required process was not completed within the allowed time. The temporary accommodation hold has been released.",
                    ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
                );
            }

            // Original booking remains untouched.
            return $extension->fresh();
        });
    }

    public function manualReleaseHold(ReservationHold $hold, User $actor, ?string $reason = null): ReservationHold
    {
        return DB::transaction(function () use ($hold, $actor, $reason) {
            $hold = ReservationHold::whereKey($hold->id)->lockForUpdate()->firstOrFail();
            if ($hold->status !== ReservationHold::STATUS_ACTIVE) {
                return $hold;
            }

            $reason = $reason ?: 'Manually released by '.$actor->name;
            $hold->update([
                'status' => ReservationHold::STATUS_RELEASED,
                'released_at' => now(),
                'release_reason' => $reason,
            ]);

            if ($hold->extension_id) {
                $extension = BookingExtension::whereKey($hold->extension_id)->lockForUpdate()->first();
                if ($extension && $extension->isOpen()) {
                    $this->expireExtension($extension, 'manual_release');
                }
            } elseif ($hold->booking_id) {
                $booking = Booking::whereKey($hold->booking_id)->lockForUpdate()->first();
                if ($booking && $booking->status === Booking::STATUS_PENDING) {
                    $this->expireBooking($booking);
                }
            }

            AuditLog::log('reservation_hold_released', $hold, null, ['by' => $actor->id, 'reason' => $reason]);
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Accommodation hold released',
                "Hold #{$hold->id} was released. ".($hold->unit?->unit_number ?? 'Unit').' may be available again if no other reservation applies.',
                ['hold_id' => $hold->id, 'booking_id' => $hold->booking_id]
            );

            return $hold->fresh();
        });
    }

    public function sendPendingReminders(): int
    {
        $sent = 0;
        $first = BookingRules::expirationReminderMinutes();
        $final = BookingRules::expirationFinalReminderMinutes();

        $bookings = Booking::with(['payment', 'accommodationUnit'])
            ->where('status', Booking::STATUS_PENDING)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '>', now())
            ->get();

        foreach ($bookings as $booking) {
            $sent += $this->maybeRemindBooking($booking, $first, $final) ? 1 : 0;
        }

        $extensions = BookingExtension::with(['payment', 'requestedUnit', 'booking'])
            ->open()
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '>', now())
            ->get();

        foreach ($extensions as $extension) {
            $sent += $this->maybeRemindExtension($extension, $first, $final) ? 1 : 0;
        }

        return $sent;
    }

    public function countdownPayload(?Carbon $expiresAt, ?string $status = null): ?array
    {
        if (! $expiresAt) {
            return null;
        }

        $seconds = max(0, now()->diffInSeconds($expiresAt, false));
        if ($expiresAt->isPast()) {
            $seconds = 0;
        }

        return [
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_at_display' => $expiresAt->timezone(config('app.timezone'))->format('m/d/Y · g:i A'),
            'remaining_seconds' => $seconds,
            'remaining_label' => $this->formatRemaining($seconds),
            'status' => $status,
            'server_now' => now()->toIso8601String(),
        ];
    }

    private function maybeRemindBooking(Booking $booking, int $first, int $final): bool
    {
        $expires = $booking->hold_expires_at;
        if (! $expires || ! $booking->user_id) {
            return false;
        }
        $minsLeft = now()->diffInMinutes($expires, false);
        if ($minsLeft < 0) {
            return false;
        }

        if ($final > 0 && $minsLeft <= $final && ! $booking->expiration_final_reminded_at) {
            NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Reservation about to expire',
                "Your booking {$booking->reference_no} is about to expire. Please complete payment to keep the temporary accommodation hold.",
                ['booking_id' => $booking->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Booking near expiration',
                "{$booking->reference_no} expires in about {$minsLeft} minute(s).",
                ['booking_id' => $booking->id]
            );
            $booking->update(['expiration_final_reminded_at' => now()]);

            return true;
        }

        if ($first > 0 && $minsLeft <= $first && ! $booking->expiration_reminded_at) {
            NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Complete your payment soon',
                "Your booking {$booking->reference_no} is still awaiting payment. Please complete the required process before the temporary reservation hold expires.",
                ['booking_id' => $booking->id]
            );
            $booking->update(['expiration_reminded_at' => now()]);

            return true;
        }

        return false;
    }

    private function maybeRemindExtension(BookingExtension $extension, int $first, int $final): bool
    {
        $expires = $extension->hold_expires_at;
        if (! $expires || ! $extension->user_id) {
            return false;
        }
        $minsLeft = now()->diffInMinutes($expires, false);
        if ($minsLeft < 0) {
            return false;
        }

        $ref = $extension->booking?->reference_no ?? ('#'.$extension->booking_id);
        if ($final > 0 && $minsLeft <= $final && ! $extension->expiration_final_reminded_at) {
            NotificationModel::notifyUser(
                $extension->user_id,
                'booking',
                'Extension about to expire',
                "Your extension request for {$ref} is about to expire. Please complete the required process to avoid losing the temporary accommodation hold.",
                ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
            );
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Extension near expiration',
                "Extension #{$extension->id} ({$ref}) expires in about {$minsLeft} minute(s).",
                ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
            );
            $extension->update(['expiration_final_reminded_at' => now()]);

            return true;
        }

        if ($first > 0 && $minsLeft <= $first && ! $extension->expiration_reminded_at) {
            NotificationModel::notifyUser(
                $extension->user_id,
                'booking',
                'Extension payment reminder',
                "Your booking extension request for {$ref} is still awaiting payment. Please complete the required process before the temporary reservation hold expires.",
                ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
            );
            $extension->update(['expiration_reminded_at' => now()]);

            return true;
        }

        return false;
    }

    private function paymentStillUnpaid(Payment $payment): bool
    {
        if ($payment->status === 'success') {
            return false;
        }
        if ($payment->status !== 'pending') {
            return true;
        }

        $xendit = app(XenditService::class);
        if ($xendit->isXenditPayment($payment)) {
            $synced = $xendit->syncQuietly($payment);
            if ($synced->status === 'success' || $xendit->moneyReceived($synced)) {
                return false;
            }
            // Active/processing gateway sessions: treat as uncertain — do not expire yet if still within grace.
            $metaStatus = strtoupper((string) data_get($synced->metadata, 'xendit.status', ''));
            if (in_array($metaStatus, ['REQUIRES_ACTION', 'PENDING'], true) && $synced->updated_at?->gt(now()->subMinutes(3))) {
                return false;
            }
        }

        if ($payment->proof_path) {
            return false;
        }

        $txn = (string) ($payment->transaction_id ?? '');
        if ($txn !== '' && ! preg_match('/^(TXN|MNL|CASH|CASH-EXT|TXN-EXT|CASH-SCH|TXN-SCH)-/', $txn)) {
            return false;
        }

        return true;
    }

    private function releaseHoldsForBooking(Booking $booking, string $reason): ?ReservationHold
    {
        $hold = ReservationHold::query()
            ->where('booking_id', $booking->id)
            ->whereNull('extension_id')
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->lockForUpdate()
            ->first();

        if ($hold) {
            $hold->update([
                'status' => ReservationHold::STATUS_EXPIRED,
                'released_at' => now(),
                'release_reason' => $reason,
            ]);
        }

        return $hold;
    }

    private function releaseHoldsForExtension(BookingExtension $extension, string $reason): ?ReservationHold
    {
        $hold = ReservationHold::query()
            ->where('extension_id', $extension->id)
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->lockForUpdate()
            ->first();

        if ($hold) {
            $hold->update([
                'status' => ReservationHold::STATUS_EXPIRED,
                'released_at' => now(),
                'release_reason' => $reason,
            ]);
        }

        return $hold;
    }

    private function sweepStaleHolds(): int
    {
        $count = 0;
        $holds = ReservationHold::query()
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->where('hold_expiration', '<=', now()->subMinutes(BookingRules::expirationGraceMinutes()))
            ->limit(100)
            ->get();

        foreach ($holds as $hold) {
            if ($hold->extension_id) {
                $ext = BookingExtension::find($hold->extension_id);
                if ($ext && $ext->isOpen()) {
                    continue; // expireDueExtensions handles with payment checks
                }
            } elseif ($hold->booking_id) {
                $booking = Booking::find($hold->booking_id);
                if ($booking && $booking->status === Booking::STATUS_PENDING) {
                    continue;
                }
            }

            $hold->update([
                'status' => ReservationHold::STATUS_EXPIRED,
                'released_at' => now(),
                'release_reason' => $hold->release_reason ?: 'Hold expired',
            ]);
            $count++;
        }

        return $count;
    }

    private function recordEvent(
        ?Booking $booking,
        ?BookingExtension $extension,
        ?ReservationHold $hold,
        string $type,
        ?Carbon $deadline,
        string $reason
    ): void {
        ExpirationEvent::create([
            'booking_id' => $booking?->id,
            'extension_id' => $extension?->id,
            'hold_id' => $hold?->id,
            'expiration_type' => $type,
            'expiration_deadline' => $deadline,
            'expiration_status' => 'expired',
            'expired_at' => now(),
            'release_reason' => $reason,
            'meta' => [
                'unit_id' => $hold?->accommodation_unit_id ?: ($extension?->requested_unit_id ?: $booking?->accommodation_unit_id),
            ],
        ]);
    }

    private function formatRemaining(int $seconds): string
    {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        return sprintf('%d:%02d', $m, $s);
    }

    private function safely(callable $action): bool
    {
        try {
            $action();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Expiration step skipped: '.$e->getMessage());

            return false;
        }
    }
}
