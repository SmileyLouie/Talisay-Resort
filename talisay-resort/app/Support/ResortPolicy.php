<?php

namespace App\Support;

use App\Models\SystemSetting;

/**
 * Cancellation, refund, and house rules shown to guests and edited under System Settings.
 * The Terms & Conditions page, the booking forms, and refund math all read from here.
 */
class ResortPolicy
{
    public static function fullRefundHours(): int
    {
        return max(1, min(720, (int) SystemSetting::get('full_refund_hours', 48)));
    }

    /** Always below the full-refund cutoff so the three windows never overlap. */
    public static function lateRefundHours(): int
    {
        return max(0, min(self::fullRefundHours() - 1, (int) SystemSetting::get('late_refund_hours', 24)));
    }

    public static function lateRefundPercent(): int
    {
        return max(0, min(100, (int) SystemSetting::get('late_cancellation_refund_percent', 50)));
    }

    public static function lastMinuteRefundPercent(): int
    {
        return max(0, min(100, (int) SystemSetting::get('same_day_cancellation_refund', 0)));
    }

    public static function refundPercentFor(float $hoursUntilStay): int
    {
        if ($hoursUntilStay >= self::fullRefundHours()) {
            return 100;
        }

        return $hoursUntilStay >= self::lateRefundHours() ? self::lateRefundPercent() : self::lastMinuteRefundPercent();
    }

    /** @return list<string> */
    public static function cancellationRules(): array
    {
        $full = self::fullRefundHours();
        $late = self::lateRefundHours();
        $lastMinute = self::lastMinuteRefundPercent();

        $rules = ["Cancel {$full} hours or more before your stay: a confirmed payment is refunded in full."];
        if ($late > 0) {
            $rules[] = "Between {$late} and {$full} hours before: " . self::lateRefundPercent() . '% of the confirmed payment is refunded. The resort keeps the rest.';
            $rules[] = "Within {$late} hours: " . ($lastMinute > 0 ? "{$lastMinute}% of the confirmed payment is refunded." : 'a confirmed payment is no longer refundable.');
        } else {
            $rules[] = "Less than {$full} hours before: " . self::lateRefundPercent() . '% of the confirmed payment is refunded.';
        }
        $rules[] = 'If the payment is still waiting for approval, or nothing has been paid yet, cancelling does not create a refund. The room or cottage is released for other guests.';

        return $rules;
    }

    public static function cancellationSummary(): string
    {
        $full = self::fullRefundHours();
        $late = self::lateRefundHours();
        $lastMinute = self::lastMinuteRefundPercent();

        if ($late === 0) {
            return "Cancel {$full} hours or more before your stay for a full refund of a confirmed payment. After that, " . self::lateRefundPercent() . '% is refunded.';
        }

        return "Cancel {$full} hours or more before your stay for a full refund of a confirmed payment. Between {$late} and {$full} hours, "
            . self::lateRefundPercent() . "% is refunded. Within {$late} hours, "
            . ($lastMinute > 0 ? "{$lastMinute}% is refunded." : 'the payment is no longer refundable.');
    }

    public static function cancellationNote(): string
    {
        return trim((string) SystemSetting::get('cancellation_policy_note', ''));
    }

    /** @return list<string> One rule per line from System Settings, or the defaults when blank. */
    public static function houseRules(): array
    {
        $saved = collect(preg_split('/\R/', (string) SystemSetting::get('resort_policies', '')))
            ->map(fn ($line) => trim(ltrim(trim($line), "-•* \t")))
            ->filter()
            ->values()
            ->all();

        return $saved !== [] ? $saved : self::defaultHouseRules();
    }

    /** @return list<string> */
    public static function defaultHouseRules(): array
    {
        $checkIn = BookingRules::display(BookingRules::checkInTime());
        $checkOut = BookingRules::display(BookingRules::checkOutTime());
        $closes = BookingRules::display(BookingRules::closingTime());

        return [
            "Overnight check-in starts at {$checkIn}. Check-out is by {$checkOut}.",
            "Day and hourly guests leave the grounds by closing time, {$closes}.",
            'Present a valid ID and your booking reference at the front desk.',
            'Keep the number of guests within the capacity of your room or cottage.',
            'Children must be watched by an adult at the beach at all times.',
            'Weapons, illegal drugs, and fireworks are not allowed in the resort.',
            'Guests pay for any damage to rooms, cottages, or resort property.',
            'Use the trash bins and help keep the beach clean.',
            'The resort is not responsible for valuables left unattended.',
        ];
    }

    public static function extraTerms(): string
    {
        return trim((string) SystemSetting::get('terms_extra', ''));
    }

    /** The public hotline, or the contact number when no separate hotline is set. */
    public static function hotline(): string
    {
        $hotline = trim((string) SystemSetting::get('public_hotline', ''));

        return $hotline !== '' ? $hotline : trim((string) SystemSetting::get('contact_phone', ''));
    }
}
