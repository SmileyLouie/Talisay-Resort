<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CancellationPolicyRule;
use App\Models\SystemSetting;
use Carbon\Carbon;

class CancellationPolicyService
{
    /**
     * Evaluate the dynamic cancellation policy for a booking and calculate the exact refund amount.
     *
     * @return array{applies: bool, days_before: int, refund_percent: int, paid_amount: float, refund_amount: float, rule_label: string}
     */
    public function evaluateCancellation(Booking $booking, ?Carbon $at = null): array
    {
        $now = ($at ? $at->copy() : now('Asia/Manila'))->startOfDay();
        $checkIn = $booking->checkInDate()->copy()->timezone('Asia/Manila')->startOfDay();
        $daysBefore = max(0, (int) $now->diffInDays($checkIn, false));
        $paidAmount = round((float) $booking->amountReceived(), 2);

        $unitType = $booking->accommodationUnit?->unit_type === 'cottage' ? 'cottage' : 'room';
        $scope = (string) SystemSetting::get('cancellation_policy_applies_to', 'room');

        // Scope check (default: rooms only — exclude cottages)
        $scopeMatches = $scope === 'both' || $scope === $unitType;
        if (! $scopeMatches || $booking->isSpecialResort()) {
            $percent = $daysBefore >= 1 ? 100 : 0;

            return [
                'applies'        => false,
                'days_before'    => $daysBefore,
                'refund_percent' => $percent,
                'paid_amount'    => $paidAmount,
                'refund_amount'  => round($paidAmount * ($percent / 100), 2),
                'rule_label'     => $unitType === 'cottage'
                    ? 'Cottages are excluded from the tiered room cancellation policy.'
                    : 'Standard policy applies.',
            ];
        }

        $rule = CancellationPolicyRule::matchFor($unitType, $daysBefore);
        if ($rule) {
            $percent = max(0, min(100, (int) $rule->refund_percent));

            return [
                'applies'        => true,
                'days_before'    => $daysBefore,
                'refund_percent' => $percent,
                'paid_amount'    => $paidAmount,
                'refund_amount'  => round($paidAmount * ($percent / 100), 2),
                'rule_label'     => $rule->label,
            ];
        }

        // Dynamic fallback using configured cancellation_window_days
        $windowDays = max(1, (int) SystemSetting::get('cancellation_window_days', 3));
        if ($daysBefore >= $windowDays) {
            $percent = 100;
            $label = "{$windowDays}+ days before arrival (Full refund)";
        } elseif ($daysBefore === max(1, $windowDays - 1)) {
            $percent = 50;
            $label = "{$daysBefore} days before arrival (50% refund)";
        } else {
            $percent = 0;
            $label = "Less than " . max(1, $windowDays - 1) . " days before arrival (No refund)";
        }

        return [
            'applies'        => true,
            'days_before'    => $daysBefore,
            'refund_percent' => $percent,
            'paid_amount'    => $paidAmount,
            'refund_amount'  => round($paidAmount * ($percent / 100), 2),
            'rule_label'     => $label,
        ];
    }

    /**
     * Evaluate whether a booking is allowed to reschedule under the dynamic Reschedule Policy.
     *
     * @return array{allowed: bool, min_days: int, days_before: int, reason: ?string}
     */
    public function evaluateReschedule(Booking $booking, ?Carbon $at = null): array
    {
        $enabled = (bool) ((int) SystemSetting::get('reschedule_enabled', 1));
        $minDays = max(0, (int) SystemSetting::get('reschedule_min_days_before', 1));
        $scope = (string) SystemSetting::get('reschedule_applies_to', 'both');

        $now = ($at ? $at->copy()->timezone('Asia/Manila') : now('Asia/Manila'))->startOfDay();
        $checkIn = Carbon::createFromFormat('Y-m-d', $booking->checkInDate()->format('Y-m-d'), 'Asia/Manila')->startOfDay();
        $daysBefore = (int) $now->diffInDays($checkIn, false);

        if (! $enabled) {
            return [
                'allowed'     => false,
                'min_days'    => $minDays,
                'days_before' => $daysBefore,
                'reason'      => 'Rescheduling is currently disabled by resort policy.',
            ];
        }

        $unitType = $booking->accommodationUnit?->unit_type === 'cottage' ? 'cottage' : 'room';
        $scopeMatches = $scope === 'both' || $scope === $unitType;

        if ($scopeMatches && $daysBefore < $minDays) {
            return [
                'allowed'     => false,
                'min_days'    => $minDays,
                'days_before' => $daysBefore,
                'reason'      => "Bookings can only be rescheduled at least {$minDays} " . ($minDays === 1 ? 'day' : 'days') . " before the check-in date.",
            ];
        }

        return [
            'allowed'     => true,
            'min_days'    => $minDays,
            'days_before' => $daysBefore,
            'reason'      => null,
        ];
    }
}
