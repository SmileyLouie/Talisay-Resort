<?php

namespace App\Http\Controllers;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebGlobalSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $user->isStaff()), 403);

        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([
                'query'  => '',
                'total'  => 0,
                'groups' => [],
            ]);
        }

        $like = '%' . addcslashes($q, '%_\\') . '%';
        $groups = [];
        $total = 0;

        // 1. Bookings (grouped by lead booking so multi-unit reservations show once)
        if ($user->isAdmin() || $user->hasPermission('bookings', 'view')) {
            $bookings = Booking::query()
                ->leadOnly()
                ->with(['user', 'accommodationUnit', 'payment'])
                ->where(function ($query) use ($like) {
                    $query->where('reference_no', 'like', $like)
                        ->orWhere('group_reference_no', 'like', $like)
                        ->orWhere('guest_name_manual', 'like', $like)
                        ->orWhere('guest_contact_manual', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('accommodationUnit', fn ($a) => $a->where('unit_number', 'like', $like));
                })
                ->latest('id')
                ->limit(5)
                ->get();

            if ($bookings->isNotEmpty()) {
                $items = $bookings->map(function (Booking $b) {
                    $guest = $b->guest_name_manual ?: ($b->user?->name ?? 'Guest');
                    $unit = $b->isSpecialResort() ? 'Exclusive Resort' : $b->groupUnitsLabel();
                    $date = $b->booking_date ? $b->booking_date->format('m/d/Y') : '';
                    $tone = match ($b->status) {
                        'paid', 'confirmed', 'checked_in', 'completed' => 'good',
                        'cancelled', 'expired', 'no_show' => 'bad',
                        default => 'warn',
                    };

                    return [
                        'title'      => $b->displayReference(),
                        'subtitle'   => trim($guest . ' · ' . $unit . ($date ? ' · ' . $date : '')),
                        'meta'       => '₱' . number_format($b->groupTotalAmount(), 2),
                        'badge'      => ucfirst(str_replace('_', ' ', (string) $b->status)),
                        'badge_tone' => $tone,
                        'url'        => route('bookings.index', ['search' => $b->reference_no]),
                    ];
                })->values()->all();

                $groups[] = [
                    'key'      => 'bookings',
                    'label'    => 'Bookings',
                    'icon'     => 'bi-calendar2-check',
                    'view_all' => route('bookings.index', ['search' => $q]),
                    'items'    => $items,
                ];
                $total += count($items);
            }
        }

        // 2. Payments
        if ($user->isAdmin() || $user->hasPermission('payments', 'view')) {
            $payments = Payment::query()
                ->with(['booking.user'])
                ->where(function ($query) use ($like) {
                    $query->where('transaction_id', 'like', $like)
                        ->orWhere('gateway', 'like', $like)
                        ->orWhereHas('booking', fn ($b) => $b
                            ->where('reference_no', 'like', $like)
                            ->orWhere('guest_name_manual', 'like', $like)
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)));
                })
                ->latest('id')
                ->limit(5)
                ->get();

            if ($payments->isNotEmpty()) {
                $items = $payments->map(function (Payment $p) {
                    $b = $p->booking;
                    $guest = $b?->guest_name_manual ?: ($b?->user?->name ?? 'Guest');
                    $ref = $b?->reference_no ?? ('Payment #' . $p->id);
                    $tone = match ($p->status) {
                        'success' => 'good',
                        'failed' => 'bad',
                        'refunded' => 'info',
                        default => 'warn',
                    };

                    return [
                        'title'      => $p->transaction_id ?: $ref,
                        'subtitle'   => $ref . ' · ' . $guest . ' · ' . strtoupper((string) $p->gateway),
                        'meta'       => '₱' . number_format((float) $p->amount, 2),
                        'badge'      => $p->status === 'success' ? 'Paid' : ucfirst((string) $p->status),
                        'badge_tone' => $tone,
                        'url'        => route('payments.show', $p),
                    ];
                })->values()->all();

                $groups[] = [
                    'key'      => 'payments',
                    'label'    => 'Payments',
                    'icon'     => 'bi-credit-card',
                    'view_all' => route('payments.index', ['search' => $q]),
                    'items'    => $items,
                ];
                $total += count($items);
            }

            // 3. Refunds
            if (RefundRequest::ready()) {
                $refunds = RefundRequest::query()
                    ->with(['booking', 'user'])
                    ->where(function ($query) use ($like) {
                        $query->where('recipient_name', 'like', $like)
                            ->orWhere('recipient_account', 'like', $like)
                            ->orWhere('payout_reference', 'like', $like)
                            ->orWhereHas('booking', fn ($b) => $b->where('reference_no', 'like', $like))
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                    })
                    ->latest('id')
                    ->limit(5)
                    ->get();

                if ($refunds->isNotEmpty()) {
                    $items = $refunds->map(function (RefundRequest $r) {
                        $ref = $r->booking?->reference_no ?? ('Refund #' . $r->id);
                        $guest = $r->recipient_name ?: ($r->user?->name ?? 'Guest');
                        $tone = match ($r->status) {
                            'refunded' => 'good',
                            'approved' => 'info',
                            'rejected' => 'bad',
                            default => 'warn',
                        };

                        return [
                            'title'      => $ref,
                            'subtitle'   => $guest . ' · ' . $r->methodLabel() . ' · ' . $r->policy_percent . '%',
                            'meta'       => '₱' . number_format((float) $r->refund_amount, 2),
                            'badge'      => $r->statusLabel(),
                            'badge_tone' => $tone,
                            'url'        => route('refunds.index', ['status' => 'all', 'search' => $ref]),
                        ];
                    })->values()->all();

                    $groups[] = [
                        'key'      => 'refunds',
                        'label'    => 'Refunds',
                        'icon'     => 'bi-arrow-counterclockwise',
                        'view_all' => route('refunds.index', ['status' => 'all', 'search' => $q]),
                        'items'    => $items,
                    ];
                    $total += count($items);
                }
            }
        }

        // 4. Rooms & Cottages
        if ($user->isAdmin() || $user->hasPermission('accommodations', 'view')) {
            $units = AccommodationUnit::query()
                ->where(function ($query) use ($like) {
                    $query->where('unit_number', 'like', $like)
                        ->orWhere('variant', 'like', $like)
                        ->orWhere('unit_type', 'like', $like);
                })
                ->orderBy('unit_number')
                ->limit(5)
                ->get();

            if ($units->isNotEmpty()) {
                $items = $units->map(function (AccommodationUnit $u) {
                    $isCottage = $u->unit_type === 'cottage';

                    return [
                        'title'      => $u->unit_number,
                        'subtitle'   => ucfirst((string) $u->variant) . ' ' . ($isCottage ? 'Cottage' : 'Room'),
                        'meta'       => '₱' . number_format((float) $u->price_per_night, 2),
                        'badge'      => ucfirst((string) ($u->status ?? 'available')),
                        'badge_tone' => ($u->status ?? 'available') === 'available' ? 'good' : 'warn',
                        'url'        => $isCottage ? route('accommodations.cottages', ['search' => $u->unit_number]) : route('accommodations.index', ['search' => $u->unit_number]),
                    ];
                })->values()->all();

                $groups[] = [
                    'key'      => 'units',
                    'label'    => 'Rooms & Cottages',
                    'icon'     => 'bi-door-closed',
                    'view_all' => route('accommodations.index', ['search' => $q]),
                    'items'    => $items,
                ];
                $total += count($items);
            }
        }

        // 5. Users & Discounts (Admin only)
        if ($user->isAdmin()) {
            $users = User::query()
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                })
                ->orderBy('name')
                ->limit(5)
                ->get();

            if ($users->isNotEmpty()) {
                $items = $users->map(function (User $u) {
                    return [
                        'title'      => $u->name,
                        'subtitle'   => trim(($u->email ?? '') . ($u->phone ? ' · ' . $u->phone : '')),
                        'meta'       => '',
                        'badge'      => ucfirst((string) $u->role),
                        'badge_tone' => $u->role === 'admin' ? 'info' : 'neutral',
                        'url'        => route('maintenance.section', ['section' => 'accounts', 'search' => $u->name]),
                    ];
                })->values()->all();

                $groups[] = [
                    'key'      => 'users',
                    'label'    => 'Guests & Accounts',
                    'icon'     => 'bi-people',
                    'view_all' => route('maintenance.section', ['section' => 'accounts', 'search' => $q]),
                    'items'    => $items,
                ];
                $total += count($items);
            }

            if (Discount::ready()) {
                $discounts = Discount::query()
                    ->where(function ($query) use ($like) {
                        $query->where('name', 'like', $like)
                            ->orWhere('code', 'like', $like);
                    })
                    ->orderBy('name')
                    ->limit(5)
                    ->get();

                if ($discounts->isNotEmpty()) {
                    $items = $discounts->map(function (Discount $d) {
                        return [
                            'title'      => $d->name,
                            'subtitle'   => $d->formattedValue() . ' · ' . $d->appliesToLabel(),
                            'meta'       => $d->code ?: '',
                            'badge'      => $d->is_active ? 'Active' : 'Inactive',
                            'badge_tone' => $d->is_active ? 'good' : 'neutral',
                            'url'        => route('maintenance.section', 'discounts'),
                        ];
                    })->values()->all();

                    $groups[] = [
                        'key'      => 'discounts',
                        'label'    => 'Discounts',
                        'icon'     => 'bi-tag',
                        'view_all' => route('maintenance.section', 'discounts'),
                        'items'    => $items,
                    ];
                    $total += count($items);
                }
            }
        }

        return response()->json([
            'query'  => $q,
            'total'  => $total,
            'groups' => $groups,
        ]);
    }
}
