<?php

namespace App\Support;

use App\Models\SystemSetting;

/**
 * Cancellation, refund, and house rules shown to guests and edited under System Settings.
 * The Terms & Conditions page, the booking forms, and refund math all read from here.
 */
class ResortPolicy
{
    public static function cancellationCutoffDays(): int
    {
        return max(1, min(30, (int) SystemSetting::get('cancellation_cutoff_days', 3)));
    }

    public static function fullRefundHours(): int
    {
        return max(1, min(720, (int) SystemSetting::get('full_refund_hours', 72)));
    }

    /**
     * Check whether a guest is allowed to cancel the given booking.
     * Guests can no longer cancel once the check-in date has arrived.
     *
     * @return array{allowed: bool, reason: ?string}
     */
    public static function canGuestCancelBooking(\App\Models\Booking $booking): array
    {
        if (! in_array($booking->status, [\App\Models\Booking::STATUS_PENDING, \App\Models\Booking::STATUS_PAID], true)) {
            return ['allowed' => false, 'reason' => 'Only pending or paid reservations can be cancelled.'];
        }

        $checkInDay = $booking->checkInDate()->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($today->gte($checkInDay)) {
            return [
                'allowed' => false,
                'reason' => 'You can no longer cancel this booking because the check-in date ('.$checkInDay->format('m/d/Y').') has already arrived.',
            ];
        }

        return ['allowed' => true, 'reason' => null];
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
        $saved = self::linesFromSetting('terms_cancellation_rules');
        if ($saved !== []) {
            return $saved;
        }

        return self::defaultCancellationRules();
    }

    /** @return list<string> */
    public static function defaultCancellationRules(): array
    {
        $full = self::fullRefundHours();
        $days = self::cancellationCutoffDays();
        $late = self::lateRefundHours();
        $lastMinute = self::lastMinuteRefundPercent();

        $rules = [
            "Cancel {$full} hours or more before your stay ({$days} days before check-in): a confirmed payment is refunded in full.",
        ];
        if ($late > 0) {
            $rules[] = "Between {$late} and {$full} hours before: " . self::lateRefundPercent() . '% of the confirmed payment is refunded. The resort keeps the rest.';
            $rules[] = "Within {$late} hours before check-in: " . ($lastMinute > 0 ? "{$lastMinute}% of the confirmed payment is refunded." : 'confirmed payments are non-refundable.');
        } else {
            $rules[] = "Less than {$full} hours ({$days} days) before check-in: " . self::lateRefundPercent() . '% of the confirmed payment is refunded.';
        }
        $rules[] = 'You can no longer cancel once the check-in date arrives.';
        $rules[] = 'If the payment is still waiting for approval, or nothing has been paid yet, cancelling does not create a refund. The room or cottage is released for other guests.';

        return $rules;
    }

    /** @return list<string> */
    public static function bookingsRules(): array
    {
        $saved = self::linesFromSetting('terms_bookings_rules');

        return $saved !== [] ? $saved : self::defaultBookingsRules();
    }

    /** @return list<string> */
    public static function defaultBookingsRules(): array
    {
        $checkIn = BookingRules::display(BookingRules::checkInTime());
        $checkOut = BookingRules::display(BookingRules::checkOutTime());
        $closes = BookingRules::display(BookingRules::closingTime());
        $holdMinutes = BookingRules::holdMinutes();
        $graceMinutes = BookingRules::noShowGraceMinutes();

        $rules = [
            'You need a guest account to book. The details on your account must be true and belong to you.',
            'A booking reserves a room or cottage for the dates or hours you choose. It is confirmed once the resort receives or approves your payment.',
            "Overnight stays: check-in from {$checkIn}, check-out by {$checkOut}. Hourly stays must end by closing time, {$closes}.",
            'Keep the number of guests within the capacity shown for the room or cottage.',
        ];
        if ($holdMinutes > 0) {
            $rules[] = "An unpaid online booking holds its room or cottage for {$holdMinutes} minutes. After that it may be released to other guests.";
        }
        if ($graceMinutes > 0) {
            $rules[] = "If you have not arrived or paid {$graceMinutes} minutes after your check-in time, the booking may be cancelled as a no-show.";
        }
        $rules[] = 'An exclusive full-resort booking is a request. Management reviews it before the whole resort is reserved for you.';

        return $rules;
    }

    /** @return list<string> */
    public static function paymentsRules(array $paymentNames = [], bool $receiptUpload = true): array
    {
        $saved = self::linesFromSetting('terms_payments_rules');

        return $saved !== [] ? $saved : self::defaultPaymentsRules($paymentNames, $receiptUpload);
    }

    /** @return list<string> */
    public static function defaultPaymentsRules(array $paymentNames = [], bool $receiptUpload = true): array
    {
        $rules = [
            'Prices are in Philippine pesos (₱) and are shown before you confirm.',
        ];
        if ($paymentNames !== []) {
            $rules[] = 'Accepted payment methods: '.implode(', ', $paymentNames).'.';
        }
        if ($receiptUpload) {
            $rules[] = 'For a receipt upload, the reference number and screenshot must match a real payment. The resort may reject a receipt it cannot verify.';
        }

        return $rules;
    }

    /** @return list<string> */
    public static function privacyRules(): array
    {
        $saved = self::linesFromSetting('terms_privacy_rules');

        return $saved !== [] ? $saved : self::defaultPrivacyRules();
    }

    /** @return list<string> */
    public static function defaultPrivacyRules(): array
    {
        $retention = BookingRules::retentionMonths();

        return [
            'The resort uses your name, contact details, and booking history to manage your stay and to contact you about it.',
            "Booking and payment records are kept for {$retention} months. If you delete your account, past bookings and payments stay in the resort's records.",
        ];
    }

    /** @return list<string> */
    private static function linesFromSetting(string $key): array
    {
        return collect(preg_split('/\R/', (string) SystemSetting::get($key, '')))
            ->map(fn ($line) => trim(ltrim(trim($line), "-•* \t")))
            ->filter()
            ->values()
            ->all();
    }

    public static function cancellationSummary(): string
    {
        $full = self::fullRefundHours();
        $days = self::cancellationCutoffDays();
        $late = self::lateRefundHours();
        $lastMinute = self::lastMinuteRefundPercent();

        if ($late === 0) {
            return "Cancel at least {$days} days ({$full} hours) before check-in for a full refund. You can no longer cancel once the check-in date arrives.";
        }

        return "Cancel at least {$days} days ({$full} hours) before check-in for a full refund. Between {$late} and {$full} hours, "
            . self::lateRefundPercent() . '% is refunded. Within ' . $late . ' hours, '
            . ($lastMinute > 0 ? "{$lastMinute}% is refunded." : 'the payment is non-refundable.')
            . ' You can no longer cancel once the check-in date arrives.';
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
            BookingRules::childFreePolicyText(),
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

    /** @return array<string, string> */
    public static function refundMethodCatalog(): array
    {
        return [
            'gcash'         => 'GCash',
            'gotyme'        => 'GoTyme',
            'bank'          => 'Bank Transfer',
            'cash'          => 'Cash at Front Desk',
            'resort_credit' => 'Resort Credit / Voucher',
        ];
    }

    public static function refundProcessingDays(): string
    {
        $val = trim((string) SystemSetting::get('refund_processing_days', '3–5 business days'));

        return $val !== '' ? $val : '3–5 business days';
    }

    /** @return list<string> */
    public static function refundMethodsEnabled(): array
    {
        $raw = (string) SystemSetting::get('refund_methods_enabled', 'gcash,gotyme,cash,resort_credit');
        $allowed = array_keys(self::refundMethodCatalog());
        $parsed = array_values(array_intersect(
            $allowed,
            array_filter(array_map('trim', explode(',', strtolower($raw))))
        ));

        return $parsed !== [] ? $parsed : ['gcash', 'gotyme', 'cash', 'resort_credit'];
    }

    public static function refundAdminFeePercent(): float
    {
        $raw = (float) SystemSetting::get('refund_admin_fee_percent', 0);

        return round(max(0.0, min(50.0, $raw)), 2);
    }

    public static function refundAllowForceMajeure(): bool
    {
        $raw = SystemSetting::get('refund_allow_force_majeure', '1');

        return ! in_array(strtolower(trim((string) $raw)), ['0', 'false', 'no', 'off'], true);
    }

    /** @return list<string> */
    public static function refundPolicySummaryLines(): array
    {
        $catalog = self::refundMethodCatalog();
        $methods = array_map(fn ($code) => $catalog[$code] ?? ucfirst($code), self::refundMethodsEnabled());
        $fee = self::refundAdminFeePercent();

        $lines = [
            'Approved refunds are processed within ' . self::refundProcessingDays() . '.',
            'Available refund channels: ' . implode(', ', $methods) . '.',
        ];
        if ($fee > 0) {
            $lines[] = 'A ' . rtrim(rtrim(number_format($fee, 2), '0'), '.') . '% refund processing fee applies to voluntary cancellations.';
        }
        if (self::refundAllowForceMajeure()) {
            $lines[] = 'Force majeure / severe weather cancellations may qualify for a full 100% refund upon management approval.';
        }

        return $lines;
    }

    // ── Reschedule Anti-Abuse & No-Show Policy ─────────────────────────────────

    public static function feePercent(string $type): string
    {
        $stored = SystemSetting::get($type.'_fee_percent', '0');

        return is_numeric($stored) && $stored >= 0 && $stored <= 100 ? (string) $stored : '0';
    }

    public static function feeCentavos(string $type, int $basis): int
    {
        return \Brick\Math\BigDecimal::of(max(0, $basis))->multipliedBy(self::feePercent($type))
            ->dividedBy(100, 0, \Brick\Math\RoundingMode::HalfUp)->toInt();
    }

    public static function maxReschedulesPerBooking(): int
    {
        return max(0, min(10, (int) SystemSetting::get('max_reschedules_per_booking', 1)));
    }

    public static function rescheduledBookingRefundable(): bool
    {
        $raw = SystemSetting::get('rescheduled_booking_refundable', '0');

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function noShowForfeitsPayment(): bool
    {
        $raw = SystemSetting::get('noshow_forfeits_payment', '1');

        return ! in_array(strtolower(trim((string) $raw)), ['0', 'false', 'no', 'off'], true);
    }

    // ── Late Check-Out, Extra Guest, Deposit & House Rules ─────────────────────

    public static function lateCheckoutGraceMinutes(): int
    {
        return max(0, min(180, (int) SystemSetting::get('late_checkout_grace_minutes', 30)));
    }

    public static function lateCheckoutHourlyFee(): float
    {
        return round(max(0.0, (float) SystemSetting::get('late_checkout_hourly_fee', 250)), 2);
    }

    public static function lateCheckoutFullNightAfter(): string
    {
        $val = trim((string) SystemSetting::get('late_checkout_full_night_after', '17:00'));

        return preg_match('/^\d{2}:\d{2}$/', $val) ? $val : '17:00';
    }

    public static function extraPersonFee(): float
    {
        return round(max(0.0, (float) SystemSetting::get('extra_person_fee', 0)), 2);
    }

    public static function exclusiveSecurityDeposit(): float
    {
        return round(max(0.0, (float) SystemSetting::get('exclusive_security_deposit', 0)), 2);
    }

    public static function petsAllowed(): bool
    {
        $raw = SystemSetting::get('policy_pets_allowed', '0');

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function outsideFoodAllowed(): bool
    {
        $raw = SystemSetting::get('policy_outside_food_allowed', '1');

        return ! in_array(strtolower(trim((string) $raw)), ['0', 'false', 'no', 'off'], true);
    }

    public static function corkageFeeNote(): string
    {
        return trim((string) SystemSetting::get('policy_corkage_note', ''));
    }

    public static function quietHours(): string
    {
        $val = trim((string) SystemSetting::get('policy_quiet_hours', '10:00 PM – 6:00 AM'));

        return $val !== '' ? $val : '10:00 PM – 6:00 AM';
    }

    // ── Data Privacy Act (RA 10173) ID Proof Retention ─────────────────────────

    public static function idProofRetentionDays(): int
    {
        return max(1, min(365, (int) SystemSetting::get('id_proof_retention_days', 30)));
    }

    public static function idPrivacyNotice(): string
    {
        $days = self::idProofRetentionDays();

        return "Data Privacy Notice (RA 10173): Uploaded Senior/PWD/Student ID photos are used solely to verify discount eligibility and are automatically deleted {$days} days after check-out or cancellation (only the masked ID reference is retained for accounting audit).";
    }

    /** @return list<string> */
    public static function stayAndPropertyPolicyLines(): array
    {
        $lines = [];
        $grace = self::lateCheckoutGraceMinutes();
        $lateFee = self::lateCheckoutHourlyFee();
        $fullAfter = self::lateCheckoutFullNightAfter();
        if ($lateFee > 0) {
            $lines[] = "Late check-out: {$grace}-minute grace period, then ₱" . number_format($lateFee, 2) . "/hour (full extra night applies after {$fullAfter}).";
        }
        $extraFee = self::extraPersonFee();
        if ($extraFee > 0) {
            $lines[] = 'Extra guest fee above standard unit capacity: ₱' . number_format($extraFee, 2) . ' per head.';
        }
        $deposit = self::exclusiveSecurityDeposit();
        if ($deposit > 0) {
            $lines[] = 'Exclusive full-resort security deposit: ₱' . number_format($deposit, 2) . ' (refundable upon damage-free check-out).';
        }
        $lines[] = self::petsAllowed() ? 'Pets are allowed on the resort grounds (must be leashed and supervised).' : 'Pets are not allowed inside rooms and resort grounds.';
        $corkage = self::corkageFeeNote();
        $lines[] = self::outsideFoodAllowed()
            ? ('Outside food and drinks are allowed' . ($corkage !== '' ? " ({$corkage})." : '.'))
            : ('Outside food and drinks are not permitted' . ($corkage !== '' ? " ({$corkage})." : '.'));
        $lines[] = 'Quiet hours are observed from ' . self::quietHours() . '.';

        return $lines;
    }

    /**
     * Build a compact, immutable snapshot of the active resort policies at booking time.
     *
     * @return array<string, mixed>
     */
    public static function buildSnapshot(): array
    {
        return [
            'captured_at'                    => now('Asia/Manila')->toIso8601String(),
            'down_payment_enabled'           => BookingRules::downPaymentEnabled(),
            'down_payment_percent'           => BookingRules::downPaymentPercent(),
            'cancellation_window_days'       => self::cancellationCutoffDays(),
            'refund_processing_days'         => self::refundProcessingDays(),
            'refund_admin_fee_percent'       => self::refundAdminFeePercent(),
            'max_reschedules_per_booking'    => self::maxReschedulesPerBooking(),
            'rescheduled_booking_refundable' => self::rescheduledBookingRefundable(),
            'noshow_forfeits_payment'        => self::noShowForfeitsPayment(),
            'late_checkout_grace_minutes'    => self::lateCheckoutGraceMinutes(),
            'late_checkout_hourly_fee'       => self::lateCheckoutHourlyFee(),
            'id_proof_retention_days'        => self::idProofRetentionDays(),
        ];
    }
}
