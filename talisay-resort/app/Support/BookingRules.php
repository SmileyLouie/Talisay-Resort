<?php

namespace App\Support;

use App\Models\SystemSetting;
use Carbon\Carbon;

/**
 * Booking rules managed under System Settings. Every reader of these
 * settings goes through here so the defaults match the settings form.
 */
class BookingRules
{
    public static function downPaymentPercent(): int
    {
        return max(0, min(100, (int) SystemSetting::get('down_payment_percent', 50)));
    }

    /** Down payment is offered only for a percent strictly between 0 and 100. */
    public static function downPaymentEnabled(): bool
    {
        $percent = self::downPaymentPercent();

        return $percent > 0 && $percent < 100;
    }

    public static function downPaymentDue(float $total, ?int $percent = null): float
    {
        $percent ??= self::downPaymentPercent();

        return round($total * max(0, min(100, $percent)) / 100, 2);
    }

    /** Minutes an unpaid online booking holds its room. 0 turns the release off. */
    public static function holdMinutes(): int
    {
        if (! self::autoExpirationEnabled()) {
            return 0;
        }

        $dedicated = (int) SystemSetting::get('booking_payment_deadline_minutes', -1);
        if ($dedicated >= 0) {
            return max(0, min(10080, $dedicated));
        }

        return max(0, (int) SystemSetting::get('hold_minutes', 120));
    }

    public static function autoExpirationEnabled(): bool
    {
        return (string) SystemSetting::get('auto_expiration_enabled', '1') !== '0';
    }

    /** Alias of holdMinutes for booking payment holds. */
    public static function bookingPaymentDeadlineMinutes(): int
    {
        return self::holdMinutes();
    }

    public static function extensionPaymentDeadlineMinutes(): int
    {
        if (! self::autoExpirationEnabled()) {
            return 0;
        }

        return max(0, min(10080, (int) SystemSetting::get('extension_payment_deadline_minutes', self::holdMinutes() ?: 30)));
    }

    public static function extensionApprovalDeadlineMinutes(): int
    {
        if (! self::autoExpirationEnabled()) {
            return 0;
        }

        return max(0, min(10080, (int) SystemSetting::get('extension_approval_deadline_minutes', 1440)));
    }

    public static function temporaryHoldMinutes(): int
    {
        if (! self::autoExpirationEnabled()) {
            return 0;
        }

        $value = (int) SystemSetting::get('temporary_hold_minutes', -1);

        return $value >= 0 ? max(0, min(10080, $value)) : self::holdMinutes();
    }

    public static function expirationReminderMinutes(): int
    {
        return max(0, min(1440, (int) SystemSetting::get('expiration_reminder_minutes', 15)));
    }

    public static function expirationFinalReminderMinutes(): int
    {
        return max(0, min(1440, (int) SystemSetting::get('expiration_final_reminder_minutes', 5)));
    }

    public static function expirationGraceMinutes(): int
    {
        return max(0, min(120, (int) SystemSetting::get('expiration_grace_minutes', 2)));
    }

    /** Minutes after check-in time before an unpaid booking counts as a no-show. 0 turns it off. */
    public static function noShowGraceMinutes(): int
    {
        return max(0, (int) SystemSetting::get('noshow_grace_minutes', 60));
    }

    public static function minNights(): int
    {
        return max(1, (int) SystemSetting::get('min_nights', 1));
    }

    public static function hourlyStaysEnabled(): bool
    {
        return (string) SystemSetting::get('hourly_stays_enabled', '1') !== '0';
    }

    public static function checkInTime(): string
    {
        return self::clock(SystemSetting::get('check_in_time'), '14:00');
    }

    public static function checkOutTime(): string
    {
        return self::clock(SystemSetting::get('check_out_time'), '12:00');
    }

    public static function openingTime(): string
    {
        return self::clock(SystemSetting::get('opening_time'), '06:00');
    }

    /** Hourly stays must end by this time. */
    public static function closingTime(): string
    {
        return self::clock(SystemSetting::get('closing_time'), '22:00');
    }

    /** @return array<string, string> Whole-hour start times that leave at least one hour before closing. */
    public static function hourlyStartTimes(): array
    {
        $open = Carbon::createFromFormat('H:i', self::openingTime());
        $close = Carbon::createFromFormat('H:i', self::closingTime());
        $first = (int) $open->format('G') + ($open->minute > 0 ? 1 : 0);
        $times = [];
        for ($hour = $first; $hour <= (int) $close->format('G') - 1; $hour++) {
            $times[sprintf('%02d:00', $hour)] = Carbon::createFromTime($hour)->format('g:i A');
        }

        return $times;
    }

    public static function defaultTimeSlot(): string
    {
        return self::display(self::checkInTime()) . ' Check-in · ' . self::display(self::checkOutTime()) . ' Check-out';
    }

    public static function display(string $clock): string
    {
        return Carbon::createFromFormat('H:i', $clock)->format('g:i A');
    }

    public static function arrivalRemindersEnabled(): bool
    {
        return (string) SystemSetting::get('precheckin_links', '0') === '1';
    }

    public static function arrivalReminderDays(): int
    {
        return max(0, min(30, (int) SystemSetting::get('precheckin_days', 2)));
    }

    public static function accessInstructions(): string
    {
        return trim((string) SystemSetting::get('access_instructions', ''));
    }

    public static function retentionMonths(): int
    {
        return max(1, (int) SystemSetting::get('data_retention_months', 24));
    }

    public static function notifyNewBooking(): bool
    {
        return (string) SystemSetting::get('notify_new_booking', '1') !== '0';
    }

    public static function notifyPaymentProof(): bool
    {
        return (string) SystemSetting::get('notify_payment_proof', '1') !== '0';
    }

    public static function extensionEnabled(): bool
    {
        return (string) SystemSetting::get('extension_enabled', '1') !== '0';
    }

    public static function maxExtensionNights(): int
    {
        return max(1, min(30, (int) SystemSetting::get('max_extension_nights', 7)));
    }

    public static function minExtensionNights(): int
    {
        return max(1, min(self::maxExtensionNights(), (int) SystemSetting::get('min_extension_nights', 1)));
    }

    /** Hours before original check-out when guests may still request an extension. */
    public static function extensionDeadlineHours(): int
    {
        return max(0, min(720, (int) SystemSetting::get('extension_deadline_hours', 6)));
    }

    public static function extensionAllowPendingPayment(): bool
    {
        return (string) SystemSetting::get('extension_allow_pending_payment', '0') === '1';
    }

    public static function extensionAllowPartial(): bool
    {
        return (string) SystemSetting::get('extension_allow_partial', '0') === '1';
    }

    public static function extensionRequiresApproval(): bool
    {
        return (string) SystemSetting::get('extension_requires_approval', '1') !== '0';
    }

    public static function extensionAllowSameDay(): bool
    {
        return (string) SystemSetting::get('extension_allow_same_day', '1') !== '0';
    }

    public static function scheduleRequestsEnabled(): bool
    {
        // Off by default (UI retired); staff/tests can still enable via system settings.
        return (string) SystemSetting::get('schedule_requests_enabled', '0') === '1';
    }

    public static function earliestCheckInTime(): string
    {
        return self::clock(SystemSetting::get('earliest_check_in_time'), '08:00');
    }

    public static function latestCheckOutTime(): string
    {
        return self::clock(SystemSetting::get('latest_check_out_time'), '18:00');
    }

    public static function earlyCheckInHourlyRate(): float
    {
        return max(0, round((float) SystemSetting::get('early_check_in_hourly_rate', 100), 2));
    }

    public static function lateCheckOutHourlyRate(): float
    {
        return max(0, round((float) SystemSetting::get('late_check_out_hourly_rate', 100), 2));
    }

    public static function scheduleMinChargeableHours(): float
    {
        return max(0.5, min(12, (float) SystemSetting::get('schedule_min_chargeable_hours', 1)));
    }

    public static function scheduleMaxExtraHours(): float
    {
        return max(1, min(16, (float) SystemSetting::get('schedule_max_extra_hours', 6)));
    }

    /** Hours reserved for housekeeping / preparation between stays. */
    public static function schedulePrepHours(): float
    {
        return max(0, min(12, (float) SystemSetting::get('schedule_prep_hours', 2)));
    }

    public static function scheduleDeadlineHours(): int
    {
        return max(0, min(720, (int) SystemSetting::get('schedule_deadline_hours', 6)));
    }

    public static function scheduleRequiresApproval(): bool
    {
        return (string) SystemSetting::get('schedule_requires_approval', '1') !== '0';
    }

    public static function scheduleAllowPendingPayment(): bool
    {
        return (string) SystemSetting::get('schedule_allow_pending_payment', '0') === '1';
    }

    private static function clock(mixed $value, string $fallback): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $fallback;
    }
}
