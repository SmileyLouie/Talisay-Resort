<?php

namespace App\Services;

use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AccommodationUnit;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingAllocation;
use App\Models\BookingExtension;
use App\Models\CapacitySchedule;
use App\Models\NotificationModel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\BookingRules;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookingExtensionService
{
    public function __construct(private BookingService $bookings) {}

    public function isEligible(Booking $booking): bool
    {
        try {
            $this->assertEligible($booking);
            return true;
        } catch (InvalidBookingTransitionException) {
            return false;
        }
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function assertEligible(Booking $booking): void
    {
        if ($booking->cancellationRequest()?->status === \App\Models\CancellationRequest::PENDING) {
            throw new InvalidBookingTransitionException('This reservation has a pending cancellation request.');
        }

        if (! BookingRules::extensionEnabled()) {
            throw new InvalidBookingTransitionException('Booking extensions are currently turned off by the resort.');
        }
        if ($booking->isSpecialResort()) {
            throw new InvalidBookingTransitionException('Exclusive full-resort bookings cannot be extended this way.');
        }
        if ($booking->isHourly()) {
            throw new InvalidBookingTransitionException('Hourly stays cannot be extended. Book additional hours as a new reservation.');
        }
        if (! $booking->accommodation_unit_id) {
            throw new InvalidBookingTransitionException('This booking has no assigned room or cottage to extend.');
        }

        $allowed = [Booking::STATUS_PENDING, Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN];
        if (! in_array($booking->status, $allowed, true)) {
            throw new InvalidBookingTransitionException('Only active or pending stays can be extended.');
        }

        $payment = $booking->payment;
        if ($payment && in_array($payment->status, ['success', 'refunded'], true)
            && $booking->balanceDue() > 0
            && ! BookingRules::extensionAllowPartial()) {
            throw new InvalidBookingTransitionException('Settle the outstanding booking balance before requesting an extension.');
        }

        $checkout = $booking->checkOutDate()->copy()->startOfDay();
        $now = now()->startOfDay();
        if ($checkout->lt($now)) {
            throw new InvalidBookingTransitionException('This stay has already ended.');
        }
        if ($checkout->equalTo($now) && ! BookingRules::extensionAllowSameDay()) {
            throw new InvalidBookingTransitionException('Same-day extensions are not allowed under the current resort policy.');
        }

        $deadlineHours = BookingRules::extensionDeadlineHours();
        if ($deadlineHours > 0) {
            $deadline = $booking->checkOutDate()->copy()->setTimeFromTimeString(BookingRules::checkOutTime())->subHours($deadlineHours);
            if (now()->greaterThan($deadline)) {
                throw new InvalidBookingTransitionException(
                    'The extension request window closed '.$deadlineHours.' hour(s) before check-out.'
                );
            }
        }

        if ($booking->openExtension()) {
            throw new InvalidBookingTransitionException('This booking already has an open extension request.');
        }
    }

    /**
     * @return array{
     *   available: bool,
     *   conflict: bool,
     *   message: string,
     *   original_check_out: string,
     *   requested_check_out: string,
     *   extension_start: string,
     *   extension_end: string,
     *   additional_nights: int,
     *   unit_id: int,
     *   unit_label: string,
     *   price_per_night: float,
     *   amount_due: float,
     *   is_transfer: bool,
     *   transfer_schedule: ?array,
     *   alternatives: array<int, array>
     * }
     *
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function preview(Booking $booking, string $newCheckOut, ?int $requestedUnitId = null): array
    {
        $this->assertEligible($booking);
        [$start, $end, $nights] = $this->normaliseExtensionWindow($booking, $newCheckOut);

        $originalUnit = $booking->accommodationUnit;
        $unitId = $requestedUnitId ?: (int) $booking->accommodation_unit_id;
        $unit = AccommodationUnit::query()->findOrFail($unitId);

        if ((int) $unit->max_occupancy < (int) $booking->guests_count) {
            throw new InvalidBookingTransitionException(
                "{$unit->unit_number} only fits {$unit->max_occupancy} guests. Your party has {$booking->guests_count}."
            );
        }
        if (! $unit->is_available) {
            throw new InvalidBookingTransitionException("{$unit->unit_number} is marked unavailable by management.");
        }

        $taxCfg = $booking->tax_registration_type ? new \App\Models\TaxConfiguration([
            'tax_name' => $booking->price_breakdown['tax']['name'] ?? 'VAT',
            'registration_type' => $booking->tax_registration_type,
            'pricing_method' => $booking->tax_pricing_method ?? 'inclusive',
            'vat_rate' => $booking->tax_rate_applied ?? 0,
        ]) : null;
        $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate([[
            'key' => 'extension',
            'category' => 'accommodation',
            'description' => $unit->unit_number.' extension — '.$nights.' '.($nights === 1 ? 'night' : 'nights'),
            'quantity' => $nights,
            'unit_price' => (float) $unit->price_per_night,
            'tax_class' => 'standard',
        ]], null, null, $taxCfg);
        $taxExemptionAmount = 0.0;
        $statutoryDiscountAmount = 0.0;
        $approvedClaims = $booking->discountClaims()->where('status', \App\Models\BookingDiscountClaim::STATUS_APPROVED)->get();
        if ($approvedClaims->isNotEmpty()) {
            $claimPricing = app(\App\Services\Pricing\DiscountClaimPricing::class);
            [$oldStay] = $claimPricing->chargeBases($booking);
            $extGrossCents = \App\Services\Pricing\BookingFinancials::centavos($breakdown->subtotal);
            $qualifyingClaim = $approvedClaims->first(function (\App\Models\BookingDiscountClaim $c) use ($booking, $oldStay) {
                $basisCents = (int) ($c->verification_basis['amount_centavos'] ?? 0);

                return (int) ($booking->guests_count ?? 1) === 1 || ($oldStay > 0 && $basisCents >= $oldStay);
            });
            if ($qualifyingClaim && $extGrossCents > 0) {
                $benefit = $claimPricing->computeClaimBenefit($booking, $qualifyingClaim, $extGrossCents);
                $recalc = $claimPricing->computeNetAndTax(
                    $booking,
                    $extGrossCents,
                    $benefit['statutory_discount_centavos'],
                    $benefit['is_vat_exempt'] ? $benefit['statutory_discount_centavos'] : 0,
                    $benefit['tax_exemption_centavos'],
                    $benefit['exempt_qualifying_centavos'],
                    $benefit['vat_exempt_sales_centavos']
                );
                $taxExemptionAmount = ($benefit['tax_exemption_centavos'] > 0 ? $benefit['tax_exemption_centavos'] : $benefit['vat_waived_centavos']) / 100;
                $statutoryDiscountAmount = $benefit['statutory_discount_centavos'] / 100;
                $taxMeta = array_replace($breakdown->tax, [
                    'vatable_sales' => $recalc['taxable_centavos'] / 100,
                    'exempt_sales' => $recalc['exempt_sales_centavos'] / 100,
                    'tax_exemption_amount' => $benefit['tax_exemption_centavos'] / 100,
                    'vat_waived_amount' => $benefit['vat_waived_centavos'] / 100,
                ]);
                $breakdown = new \App\Support\Pricing\PriceBreakdown(
                    $breakdown->lines,
                    $breakdown->subtotal,
                    $statutoryDiscountAmount,
                    $recalc['taxable_centavos'] / 100,
                    $recalc['tax_centavos'] / 100,
                    $breakdown->fees,
                    $recalc['total_centavos'] / 100,
                    $taxMeta,
                    array_replace($breakdown->payment, ['grand_total' => $recalc['total_centavos'] / 100, 'amount_due' => $recalc['total_centavos'] / 100]),
                    $breakdown->taxNote
                );
            }
        }
        $amount = $breakdown->grandTotal;
        $isTransfer = (int) $unit->id !== (int) $booking->accommodation_unit_id;
        $available = $this->unitFreeForExtension($unit, $start, $end, (int) $booking->id);

        $alternatives = [];
        $message = '';
        if ($available) {
            $message = $isTransfer
                ? "{$unit->unit_number} is available for the extension period."
                : 'Your current accommodation is available for the requested extension.';
        } else {
            $message = 'Extension Unavailable. Unfortunately, this accommodation has already been reserved for part of your requested extension period. Please select another available accommodation or choose a different extension date.';
            $alternatives = $this->findAlternatives($booking, $start, $end)
                ->map(fn (AccommodationUnit $alt) => $this->alternativePayload($alt, $nights))
                ->values()
                ->all();
            if ($alternatives === []) {
                $message .= ' No alternative rooms or cottages are free for the full requested period.';
            }
        }

        $schedule = null;
        if ($isTransfer && $originalUnit) {
            $schedule = [
                'original' => [
                    'unit' => $originalUnit->unit_number,
                    'start' => $booking->checkInDate()->toDateString(),
                    'end' => $start,
                ],
                'extension' => [
                    'unit' => $unit->unit_number,
                    'start' => $start,
                    'end' => $end,
                ],
            ];
        }

        return [
            'available' => $available,
            'conflict' => ! $available,
            'message' => $message,
            'original_check_out' => $booking->checkOutDate()->toDateString(),
            'requested_check_out' => $end,
            'extension_start' => $start,
            'extension_end' => $end,
            'additional_nights' => $nights,
            'unit_id' => (int) $unit->id,
            'unit_label' => $unit->unit_number.' — '.$unit->variant_label.' '.$unit->type_label,
            'price_per_night' => round((float) $unit->price_per_night, 2),
            'amount_due' => $amount,
            'price_breakdown' => $breakdown->toArray(),
            'is_transfer' => $isTransfer,
            'transfer_schedule' => $schedule,
            'alternatives' => $alternatives,
            'original_amount' => round((float) $booking->total_amount, 2),
            'payment_status' => $booking->payment?->status,
            'guests_count' => (int) $booking->guests_count,
            'check_in' => $booking->checkInDate()->toDateString(),
            'current_unit' => $originalUnit?->unit_number,
        ];
    }

    /**
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function submit(
        Booking $booking,
        string $newCheckOut,
        ?int $requestedUnitId,
        ?string $paymentMethod,
        ?string $notes,
        User $actor
    ): BookingExtension {
        $preview = $this->preview($booking, $newCheckOut, $requestedUnitId);
        if (! $preview['available']) {
            throw new BookingConflictException($preview['message']);
        }

        $method = $paymentMethod ?: ($booking->payment?->gateway ?: 'gcash');
        if (! in_array($method, array_keys(PaymentMethod::labels()), true)) {
            $method = 'gcash';
        }

        return DB::transaction(function () use ($booking, $preview, $method, $notes, $actor) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertEligible($booking);

            $unit = AccommodationUnit::whereKey($preview['unit_id'])->lockForUpdate()->firstOrFail();
            if (! $this->unitFreeForExtension($unit, $preview['extension_start'], $preview['extension_end'], (int) $booking->id)) {
                throw new BookingConflictException(
                    'Extension Unavailable. This accommodation was just reserved. Please choose another date or alternative.'
                );
            }

            $this->bookings->checkStay(
                $unit,
                $preview['extension_start'],
                $preview['extension_end'],
                (int) $booking->guests_count
            );

            $status = BookingExtension::STATUS_UNDER_REVIEW;
            if ($preview['amount_due'] > 0 && ! PaymentMethod::isCash($method)) {
                $status = BookingExtension::STATUS_AWAITING_PAYMENT;
            } elseif (! BookingRules::extensionRequiresApproval() && ($preview['amount_due'] <= 0 || PaymentMethod::isCash($method))) {
                $status = BookingExtension::STATUS_APPROVED;
            }

            $extension = BookingExtension::create([
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'original_unit_id' => $booking->accommodation_unit_id,
                'requested_unit_id' => $preview['unit_id'],
                'original_check_out' => $preview['original_check_out'],
                'requested_check_out' => $preview['requested_check_out'],
                'extension_start' => $preview['extension_start'],
                'extension_end' => $preview['extension_end'],
                'additional_nights' => $preview['additional_nights'],
                'amount_due' => $preview['amount_due'],
                'status' => $status,
                'payment_method' => $method,
                'notes' => $notes,
            ]);

            if ($preview['amount_due'] > 0) {
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'amount' => $preview['amount_due'],
                    'gateway' => $method,
                    'payment_channel' => $method,
                    'status' => 'pending',
                    'is_cash_on_arrival' => PaymentMethod::isCash($method),
                    'transaction_id' => (PaymentMethod::isCash($method) ? 'CASH' : 'TXN').'-EXT-'.$extension->id,
                    'metadata' => [
                        'is_extension_charge' => true,
                        'extension_id' => $extension->id,
                        'stay_total' => $preview['amount_due'],
                        'amount_collected' => 0,
                        'paid_amount' => 0,
                        'source' => 'extension',
                    ],
                ]);
                $extension->update(['payment_id' => $payment->id]);
            }

            AuditLog::log('booking_extension_requested', $extension, null, $extension->toArray());

            if ($booking->user_id) {
                NotificationModel::notifyUser(
                    $booking->user_id,
                    'booking',
                    'Extension request submitted',
                    "Your booking extension request for {$booking->reference_no} has been submitted successfully. Please wait while your request is being processed.",
                    ['booking_id' => $booking->id, 'extension_id' => $extension->id]
                );
            }
            NotificationModel::notifyAdminsAndStaff(
                'booking',
                'Booking extension requested',
                ($actor->name ?: 'A guest')." requested a {$preview['additional_nights']}-night extension for {$booking->reference_no}"
                    .' ('.$preview['extension_start'].' → '.$preview['extension_end'].', ₱'.number_format($preview['amount_due'], 2).').',
                ['booking_id' => $booking->id, 'extension_id' => $extension->id]
            );

            $fresh = $extension->fresh(['payment', 'requestedUnit', 'originalUnit', 'booking']);
            if (in_array($status, [
                BookingExtension::STATUS_AWAITING_PAYMENT,
                BookingExtension::STATUS_UNDER_REVIEW,
                BookingExtension::STATUS_REQUESTED,
                BookingExtension::STATUS_APPROVED,
            ], true) && $status !== BookingExtension::STATUS_CONFIRMED) {
                app(ExpirationService::class)->createExtensionHold($fresh);
            }

            if ($status === BookingExtension::STATUS_APPROVED && ! BookingRules::extensionRequiresApproval()) {
                return $this->confirmApply($extension->fresh());
            }

            return $extension->fresh(['payment', 'requestedUnit', 'originalUnit', 'booking']);
        });
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function approve(BookingExtension $extension, User $staff): BookingExtension
    {
        if (! in_array($extension->status, [
            BookingExtension::STATUS_REQUESTED,
            BookingExtension::STATUS_UNDER_REVIEW,
            BookingExtension::STATUS_AWAITING_PAYMENT,
            BookingExtension::STATUS_APPROVED,
        ], true)) {
            throw new InvalidBookingTransitionException('This extension request cannot be approved in its current state.');
        }

        $payment = $extension->payment;
        if ($payment && $payment->status === 'pending' && ! PaymentMethod::isCash($payment->gateway)
            && round((float) $extension->amount_due, 2) > 0
            && ! $payment->proof_path && ! $payment->guestReference()) {
            throw new InvalidBookingTransitionException('The guest still needs to complete the online extension payment.');
        }

        $extension->update([
            'status' => BookingExtension::STATUS_APPROVED,
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);
        AuditLog::log('booking_extension_approved', $extension);

        return $this->confirmApply($extension->fresh());
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function reject(BookingExtension $extension, User $staff, ?string $reason = null): BookingExtension
    {
        if (! $extension->isOpen()) {
            throw new InvalidBookingTransitionException('Only an open extension request can be rejected.');
        }

        $extension->update([
            'status' => BookingExtension::STATUS_REJECTED,
            'rejection_reason' => $reason ?: 'Rejected by the resort.',
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);

        if ($extension->payment && $extension->payment->status === 'pending') {
            $extension->payment->update(['status' => 'failed']);
        }

        AuditLog::log('booking_extension_rejected', $extension);

        if ($extension->user_id) {
            NotificationModel::notifyUser(
                $extension->user_id,
                'booking',
                'Extension request rejected',
                'Your booking extension request could not be approved. '
                    .($extension->rejection_reason ?: 'Please contact the front desk for details.'),
                ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
            );
        }

        return $extension->fresh();
    }

    /**
     * @throws InvalidBookingTransitionException
     */
    public function cancelByGuest(BookingExtension $extension, User $actor): BookingExtension
    {
        if ((int) $extension->user_id !== (int) $actor->id && ! $actor->isAdmin()) {
            throw new InvalidBookingTransitionException('You can only cancel your own extension request.');
        }
        if (! $extension->isOpen()) {
            throw new InvalidBookingTransitionException('This extension request can no longer be cancelled.');
        }

        $extension->update(['status' => BookingExtension::STATUS_CANCELLED]);
        if ($extension->payment && $extension->payment->status === 'pending') {
            $extension->payment->update(['status' => 'failed']);
        }

        AuditLog::log('booking_extension_cancelled', $extension);
        NotificationModel::notifyAdminsAndStaff(
            'booking',
            'Extension request cancelled',
            "Extension #{$extension->id} for booking ".($extension->booking?->reference_no ?? $extension->booking_id).' was cancelled by the guest.',
            ['booking_id' => $extension->booking_id, 'extension_id' => $extension->id]
        );

        return $extension->fresh();
    }

    /**
     * Apply a approved extension to the booking record.
     *
     * @throws InvalidBookingTransitionException
     * @throws BookingConflictException
     */
    public function confirmApply(BookingExtension $extension): BookingExtension
    {
        return DB::transaction(function () use ($extension) {
            $extension = BookingExtension::whereKey($extension->id)->lockForUpdate()->firstOrFail();
            if ($extension->status === BookingExtension::STATUS_CONFIRMED) {
                return $extension;
            }
            if (! in_array($extension->status, [
                BookingExtension::STATUS_APPROVED,
                BookingExtension::STATUS_UNDER_REVIEW,
            ], true) && ! (
                $extension->status === BookingExtension::STATUS_AWAITING_PAYMENT
                && $extension->payment?->status === 'success'
            )) {
                if ($extension->status !== BookingExtension::STATUS_APPROVED) {
                    throw new InvalidBookingTransitionException('Approve the extension before confirming it.');
                }
            }

            $booking = Booking::whereKey($extension->booking_id)->lockForUpdate()->firstOrFail();
            $unit = AccommodationUnit::whereKey($extension->requested_unit_id)->lockForUpdate()->firstOrFail();
            $start = $extension->extension_start->toDateString();
            $end = $extension->extension_end->toDateString();

            if (! $this->unitFreeForExtension($unit, $start, $end, (int) $booking->id, (int) $extension->id)) {
                $extension->update(['status' => BookingExtension::STATUS_CONFLICT]);
                throw new BookingConflictException(
                    'Extension Unavailable. The accommodation is no longer free for the extension period.'
                );
            }

            $this->bookings->checkStay($unit, $start, $end, (int) $booking->guests_count);

            $oldCheckout = $booking->checkOutDate()->toDateString();
            $isTransfer = (int) $unit->id !== (int) $booking->accommodation_unit_id;

            // Preserve original segment allocation when transferring for the extension only.
            if ($isTransfer) {
                $this->ensureOriginalAllocation($booking);
                BookingAllocation::create([
                    'booking_id' => $booking->id,
                    'accommodation_unit_id' => $unit->id,
                    'extension_id' => $extension->id,
                    'start_date' => $start,
                    'end_date' => $end,
                    'allocation_type' => BookingAllocation::TYPE_EXTENSION,
                    'status' => BookingAllocation::STATUS_ACTIVE,
                ]);
                // Keep original unit on the booking for history; checkout moves forward.
                // Availability for original unit ends at original checkout (already correct).
                // For conflict checks on the extended nights, allocation + extension holds cover the new unit.
                // Also update primary unit only if NOT a transfer-only-extension — plan says preserve original.
            } else {
                $this->ensureOriginalAllocation($booking);
                BookingAllocation::create([
                    'booking_id' => $booking->id,
                    'accommodation_unit_id' => $unit->id,
                    'extension_id' => $extension->id,
                    'start_date' => $start,
                    'end_date' => $end,
                    'allocation_type' => BookingAllocation::TYPE_EXTENSION,
                    'status' => BookingAllocation::STATUS_ACTIVE,
                ]);
            }

            $auditTrail = app(\App\Services\Pricing\FinancialAuditTrail::class);
            $auditTrail->ensureOriginalSnapshot($booking);
            $booking->refresh();
            $beforeFinancials = app(\App\Services\Pricing\BookingFinancials::class)->forBooking($booking)['financials'];

            $nights = max(1, (int) $booking->checkInDate()->diffInDays($extension->extension_end));
            $booking->update([
                'check_out_date' => $end,
                'nights_count' => $nights,
                'total_amount' => round((float) $booking->total_amount + (float) $extension->amount_due, 2),
                'modified_at' => now(),
                'modification_notes' => trim(($booking->modification_notes ? $booking->modification_notes.' ' : '')
                    .'Extended to '.$end
                    .($isTransfer ? ' (extension on '.$unit->unit_number.')' : '')),
            ]);

            $afterFinancials = app(\App\Services\Pricing\BookingFinancials::class)->forBooking($booking->fresh())['financials'];
            $auditTrail->recordAdjustment(
                $booking->fresh(),
                'extension',
                'Stay extended to '.$end.' (+'.$extension->additional_nights.' '.($extension->additional_nights === 1 ? 'night' : 'nights').')',
                $beforeFinancials,
                $afterFinancials,
                ['reason' => 'Confirmed booking extension #'.$extension->id]
            );

            // Same-unit extensions need the booking's unit occupancy to cover new dates —
            // primary accommodation_unit_id already points at the unit, so extending checkout is enough.
            // Transfer extensions keep original unit_id; extended nights are on booking_allocations.
            // Conflict checker uses accommodation_unit_id OR special_resort — so transfer nights on another
            // unit would NOT be blocked by the booking row alone. Allocations + extension holds fill that gap.
            // For same-unit, extending check_out_date makes getConflictingBooking cover the new range.

            if ($isTransfer) {
                // Also register a lightweight "shadow" by storing requested unit in metadata-like notes;
                // availability for the transfer unit is enforced via active allocations + open extensions.
            }

            $extension->update([
                'status' => BookingExtension::STATUS_CONFIRMED,
                'approved_at' => $extension->approved_at ?: now(),
            ]);
            app(ExpirationService::class)->convertHoldForExtension($extension);

            CapacitySchedule::recalculateForBooking($booking->fresh());
            AuditLog::log('booking_extension_confirmed', $extension, ['check_out' => $oldCheckout], [
                'check_out' => $end,
                'amount' => (float) $extension->amount_due,
                'unit_id' => $unit->id,
                'transfer' => $isTransfer,
            ]);

            $fresh = $booking->fresh(['payment', 'accommodationUnit', 'user']);
            app(SupabaseSyncService::class)->pushBooking($fresh);

            if ($fresh->user_id) {
                NotificationModel::notifyUser(
                    $fresh->user_id,
                    'booking',
                    'Extension confirmed',
                    "Your booking extension has been confirmed. Your updated check-out date is "
                        .Carbon::parse($end)->format('m/d/Y')
                        .($isTransfer
                            ? ". Transfer schedule: stay in {$extension->originalUnit?->unit_number} until "
                                .Carbon::parse($start)->format('m/d/Y').', then move to '.$unit->unit_number.'.'
                            : '.'),
                    ['booking_id' => $fresh->id, 'extension_id' => $extension->id]
                );
            }

            return $extension->fresh(['payment', 'requestedUnit', 'originalUnit', 'booking', 'allocations']);
        });
    }

    /**
     * @return Collection<int, AccommodationUnit>
     */
    public function findAlternatives(Booking $booking, string $start, string $end): Collection
    {
        $guests = (int) $booking->guests_count;
        $preferredType = $booking->accommodationUnit?->unit_type;

        return AccommodationUnit::available()
            ->where('id', '!=', $booking->accommodation_unit_id)
            ->where('max_occupancy', '>=', $guests)
            ->orderBy('price_per_night')
            ->get()
            ->filter(fn (AccommodationUnit $unit) => $this->unitFreeForExtension($unit, $start, $end, (int) $booking->id))
            ->sortBy(function (AccommodationUnit $unit) use ($preferredType) {
                $typeRank = $preferredType && $unit->unit_type === $preferredType ? 0 : 1;

                return sprintf('%d-%010.2f-%s', $typeRank, (float) $unit->price_per_night, $unit->unit_number);
            })
            ->values();
    }

    public function unitFreeForExtension(
        AccommodationUnit $unit,
        string $start,
        string $end,
        int $excludeBookingId,
        ?int $exceptExtensionId = null
    ): bool {
        if (Booking::getConflictingBooking($unit->id, $start, $end, $excludeBookingId)) {
            return false;
        }

        $hold = BookingExtension::holdingUnit($unit->id, $start, $end, $exceptExtensionId)
            ->where('booking_id', '!=', $excludeBookingId)
            ->exists();
        if ($hold) {
            return false;
        }

        $allocationConflict = BookingAllocation::active()
            ->where('accommodation_unit_id', $unit->id)
            ->where('booking_id', '!=', $excludeBookingId)
            ->whereDate('start_date', '<', $end)
            ->whereDate('end_date', '>', $start)
            ->exists();

        return ! $allocationConflict;
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     *
     * @throws InvalidBookingTransitionException
     */
    private function normaliseExtensionWindow(Booking $booking, string $newCheckOut): array
    {
        $start = $booking->checkOutDate()->toDateString();
        $end = Carbon::parse($newCheckOut)->toDateString();
        if ($end <= $start) {
            throw new InvalidBookingTransitionException('Choose a new check-out date after the current check-out.');
        }
        $maxDate = \App\Support\BookingRules::maxBookingDate();
        if (Carbon::parse($end)->gt($maxDate)) {
            throw new InvalidBookingTransitionException('Reservations can only be booked up to 1 year in advance (latest date: '.$maxDate->format('m/d/Y').').');
        }

        $nights = (int) Carbon::parse($start)->diffInDays(Carbon::parse($end));
        $min = BookingRules::minExtensionNights();
        $max = BookingRules::maxExtensionNights();
        if ($nights < $min) {
            throw new InvalidBookingTransitionException("Extensions must be at least {$min} night(s).");
        }
        if ($nights > $max) {
            throw new InvalidBookingTransitionException("Extensions cannot exceed {$max} night(s).");
        }

        return [$start, $end, $nights];
    }

    private function alternativePayload(AccommodationUnit $unit, int $nights): array
    {
        $images = is_array($unit->images) ? $unit->images : [];
        $image = $images[0] ?? null;
        $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate([[
            'key' => 'extension',
            'category' => 'accommodation',
            'description' => $unit->unit_number.' extension — '.$nights.' '.($nights === 1 ? 'night' : 'nights'),
            'quantity' => $nights,
            'unit_price' => (float) $unit->price_per_night,
            'tax_class' => 'standard',
        ]]);

        return [
            'id' => $unit->id,
            'name' => $unit->unit_number,
            'type' => $unit->type_label,
            'variant' => $unit->variant_label,
            'capacity' => (int) $unit->max_occupancy,
            'amenities' => $unit->amenities ?? [],
            'price_per_night' => round((float) $unit->price_per_night, 2),
            'extension_total' => $breakdown->grandTotal,
            'price_breakdown' => $breakdown->toArray(),
            'image' => $image,
            'available' => true,
        ];
    }

    private function ensureOriginalAllocation(Booking $booking): void
    {
        $exists = BookingAllocation::query()
            ->where('booking_id', $booking->id)
            ->where('allocation_type', BookingAllocation::TYPE_ORIGINAL)
            ->where('status', BookingAllocation::STATUS_ACTIVE)
            ->exists();

        if ($exists || ! $booking->accommodation_unit_id) {
            return;
        }

        BookingAllocation::create([
            'booking_id' => $booking->id,
            'accommodation_unit_id' => $booking->accommodation_unit_id,
            'extension_id' => null,
            'start_date' => $booking->checkInDate()->toDateString(),
            'end_date' => $booking->checkOutDate()->toDateString(),
            'allocation_type' => BookingAllocation::TYPE_ORIGINAL,
            'status' => BookingAllocation::STATUS_ACTIVE,
        ]);
    }
}
