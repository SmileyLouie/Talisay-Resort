<?php

namespace App\Http\Controllers;

// ============================================================
// WebControllers.php — Central Application Logic Engine
// ============================================================
// Contains all primary business logic and web request handlers.
// Individual controller classes inherit from WebControllers.
// ============================================================

use App\Events\BookingUpdated;
use App\Events\CapacityUpdated;
use App\Exceptions\BookingConflictException;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\AuditLog;
use App\Services\AccountChangeVerifier;
use App\Services\BookingExtensionService;
use App\Services\BookingScheduleRequestService;
use App\Services\BookingService;
use App\Services\ExpirationService;
use App\Models\Booking;
use App\Models\BookingExtension;
use App\Models\BookingScheduleRequest;
use App\Models\ExpirationEvent;
use App\Models\ReservationHold;
use App\Models\CapacitySchedule;
use App\Models\ChatbotConfig;
use App\Models\ChatbotConversation;
use App\Models\ChatbotIntent;
use App\Models\ChatbotLog;
use App\Models\ChatbotMessage;
use App\Models\AccommodationUnit;
use App\Models\PaymentMethod;
use App\Support\PortalSites;
use App\Support\SignupChecks;
use App\Models\Payment;
use App\Models\Review;
use App\Models\SystemSetting;
use App\Models\TourAsset;
use App\Models\User;
use App\Services\ChatbotAIService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

class WebControllers extends Controller
{
    /** @var array<string, \Illuminate\Support\Collection> */
    private array $dashboardStays = [];

    // ─── Dashboard Logic ──────────────────────────────────────
    public function dashboardIndex()
    {
        $today = now()->toDateString();
        $stayDate = 'date(coalesce(check_in_date, booking_date))';

        $totalUnits = AccommodationUnit::count();
        $done = [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED];

        // Today: who comes in, who leaves, who is here, what came in (aligned 1:1 with Check-In & Out Monitoring, grouped by lead booking).
        $recentStays = Booking::query()
            ->leadOnly()
            ->whereIn('status', [
                Booking::STATUS_PAID,
                Booking::STATUS_CHECKED_IN,
                Booking::STATUS_CHECKED_OUT,
                Booking::STATUS_COMPLETED,
            ])
            ->where(function ($q) {
                $q->where('booking_type', '!=', 'special_resort')
                    ->orWhere('admin_approval_status', 'approved');
            })
            ->whereRaw("$stayDate between ? and ?", [now()->subDays(365)->toDateString(), $today])
            ->get();
        $arrivals = $recentStays->filter(fn(Booking $b) => $b->arrivalAt()->isToday());
        $departures = $recentStays->filter(fn(Booking $b) => $b->departureAt()->isToday());
        $inHouse = Booking::query()->leadOnly()->where('status', Booking::STATUS_CHECKED_IN)->get();
        $dueCheckOuts = $inHouse->filter(fn(Booking $b) => $b->departureAt()->toDateString() <= $today);
        $todayStats = [
            'arrivals' => $arrivals->count(),
            'arrived' => $arrivals->filter(fn(Booking $b) => in_array($b->status, [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true))->count(),
            'departures' => $departures->count(),
            'departed' => $departures->filter(fn(Booking $b) => in_array($b->status, [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true))->count(),
        ];
        $todayStats['to_arrive'] = max(0, $todayStats['arrivals'] - $todayStats['arrived']);
        $todayStats['to_checkout'] = $dueCheckOuts->count();
        $todayStats['in_house'] = $inHouse->count();
        $todayStats['in_house_guests'] = (int) $inHouse->sum(fn(Booking $b) => $b->groupGuestsCount());
        $todayStats['new'] = Booking::query()->leadOnly()->whereDate('created_at', $today)->count();
        $pendingCount = Booking::query()->leadOnly()->where('status', Booking::STATUS_PENDING)->count();
        $resortCapacity = \App\Models\CapacitySchedule::visitorCap();

        $refundBase = Payment::query()->whereHas('booking');
        $refundsDue = (clone $refundBase)
            ->with('booking')
            ->whereIn('status', ['success', 'refunded'])
            ->whereHas('booking', fn($booking) => $booking->where('status', Booking::STATUS_CANCELLED))
            ->get()
            ->filter(fn(Payment $payment) => $payment->refundState() === 'due');
        $refundDueCount = $refundsDue->count();
        $refundDueTotal = round($refundsDue->sum(fn(Payment $payment) => $payment->suggestedRefund()), 2);
        $refundsSent = (clone $refundBase)
            ->whereNotNull('metadata')
            ->get(['id', 'metadata'])
            ->filter(fn(Payment $payment) => $payment->refundSent());
        $refundSentCount = $refundsSent->count();
        $refundSentTotal = round($refundsSent->sum(fn(Payment $payment) => (float) $payment->refundSent()['amount']), 2);

        $receipts = Payment::receiptsBetween(now()->subMonths(5)->startOfMonth(), now());
        $revenueIn = fn($from, $to) => round($receipts->filter(fn($row) => $row[0]->between($from, $to))->sum(fn($row) => $row[1]), 2);
        $monthlyRevenue = $revenueIn(now()->startOfMonth(), now());
        $lastMonthRevenue = $revenueIn(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth());

        $toVerify = Payment::query()
            ->where('status', 'pending')
            ->where('is_cash_on_arrival', false)
            ->whereHas('booking', fn($b) => $b->where('status', '!=', Booking::STATUS_CANCELLED))
            ->get(['id', 'amount']);
        $toVerifyCount = $toVerify->count();
        $toVerifyTotal = round((float) $toVerify->sum('amount'), 2);

        $owing = Booking::query()
            ->leadOnly()
            ->with('payment')
            ->whereIn('status', [Booking::STATUS_PAID, Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])
            ->get()
            ->filter(fn(Booking $b) => $b->groupBalanceDue() > 0.005);
        $balanceDueCount = $owing->count();
        $balanceDueTotal = round($owing->sum(fn(Booking $b) => $b->groupBalanceDue()), 2);

        $recentBookings = Booking::with(['user', 'accommodationUnit', 'payment', 'activities'])
            ->leadOnly()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(5)
            ->get();
        $paymentMethodNames = PaymentMethod::labels();
        $paymentMethodIcons = PaymentMethod::ready()
            ? PaymentMethod::query()->pluck('icon', 'code')
            : collect();

        $payStatusLabels = [
            'pending' => __('Pending'),
            'success' => __('Paid'),
            'failed' => __('Failed'),
            'refunded' => __('Refunded'),
        ];

        $dashboardBookingDetails = [];
        foreach ($recentBookings as $b) {
            $hourIn = $hourOut = null;
            if ($b->isHourly() && $b->hour_start) {
                [$hourIn, $hourOut] = $b->stayWindow();
            }
            $sibs = $b->groupSiblings();
            $pay = $b->payment;
            $balanceDue = $b->groupBalanceDue();
            $amountReceived = round((float) $sibs->sum(fn($sb) => (float) $sb->amountReceived()), 2);
            $grpRefundSentAmt = round((float) $sibs->sum(fn($sb) => (float) ($sb->payment?->refundSent()['amount'] ?? 0)), 2);
            $overpaidAmt = $b->status !== Booking::STATUS_CANCELLED
                ? round(max(0.0, $amountReceived - $b->groupTotalAmount()), 2)
                : 0.0;
            $payStateLabel = '—';
            $payStateClass = 'pending';
            if ($pay) {
                if ($b->status === Booking::STATUS_CANCELLED && $amountReceived <= 0 && $grpRefundSentAmt <= 0) {
                    $payStateLabel = __('Unpaid (Cancelled)');
                    $payStateClass = 'failed';
                } elseif ($pay->refundState() === 'due') {
                    $payStateLabel = __('Refund due');
                    $payStateClass = 'pending';
                } elseif ($grpRefundSentAmt > 0 && $pay->status === 'success') {
                    $payStateLabel = __('Partial refund');
                    $payStateClass = 'refunded';
                } elseif ($overpaidAmt > 0.005) {
                    $payStateLabel = __('Overpaid');
                    $payStateClass = 'success';
                } elseif ($pay->status === 'success' && $balanceDue > 0) {
                    $payStateLabel = __('Partially paid');
                    $payStateClass = 'partial';
                } elseif ($pay->status === 'pending' && $pay->is_cash_on_arrival && $b->status !== Booking::STATUS_CANCELLED) {
                    $payStateLabel = __('Pay at arrival');
                    $payStateClass = 'pending';
                } else {
                    $payStateLabel = $payStatusLabels[$pay->status] ?? ucfirst((string) $pay->status);
                    $payStateClass = (string) $pay->status;
                }
            }
            $dashDisplayTotal = ($b->status === Booking::STATUS_CANCELLED)
                ? ($grpRefundSentAmt > 0 ? round(max(0.0, $amountReceived), 2) : 0.0)
                : $b->groupTotalAmount();
            $payMeta = is_array($pay?->metadata) ? $pay->metadata : [];
            $durationLabel = $b->isHourly()
                ? ((int) ($b->hours_count ?: 1) . ' ' . ((int) ($b->hours_count ?: 1) === 1 ? 'hour' : 'hours'))
                : ((int) ($b->nights_count ?: 1) . ' ' . ((int) ($b->nights_count ?: 1) === 1 ? 'night' : 'nights'));

            $dashboardBookingDetails[(string) $b->id] = [
                'id' => $b->id,
                'ref' => $b->displayReference(),
                'status_stage' => (string) $b->displayStage(),
                'status_label' => (string) __($b->listStageLabel()),
                'stay_type' => $b->isSpecialResort() ? __('Exclusive') : ($b->isHourly() ? __('Hourly') : __('Nightly')),
                'booking_source' => ucfirst((string) ($b->booking_source ?: 'online')),
                'created_at' => ph_date($b->created_at, 'm/d/Y g:i A'),
                'check_in' => ph_date($hourIn ?? $b->checkInDate(), 'm/d/Y'),
                'check_out' => ph_date($hourOut ?? $b->checkOutDate(), 'm/d/Y'),
                'time_range' => ($hourIn && $hourOut) ? (ph_date($hourIn, 'g:i A') . ' - ' . ph_date($hourOut, 'g:i A')) : null,
                'duration_label' => $durationLabel,
                'is_special' => $b->isSpecialResort(),
                'unit_id' => $b->accommodation_unit_id ? (string) $b->accommodation_unit_id : null,
                'unit_name' => $b->isSpecialResort() ? __('Full resort') : $b->groupUnitsLabel(),
                'unit_variant' => $b->isSpecialResort() ? __('Exclusive full resort') : $b->groupVariantsLabel(),
                'guest_name' => (string) ($b->guest_name ?: ($b->user->name ?? '—')),
                'guest_email' => (string) ($b->user->email ?? '—'),
                'guest_contact' => (string) ($b->guest_contact ?: ($b->user->phone ?? '—')),
                'guests_count' => $b->groupGuestsCount(),
                'adults' => (int) $sibs->sum(fn($sb) => (int) ($sb->adults ?? 0)),
                'children' => (int) $sibs->sum(fn($sb) => (int) ($sb->children ?? 0)),
                'special_requests' => (string) ($b->special_requests ?? ''),
                'activities' => $sibs->flatMap(fn($sb) => $sb->activities ?? collect())->map(fn($act) => [
                    'title' => (string) ($act->title ?? $act->activity_name ?? 'Activity'),
                    'amount' => round((float) ($act->total_price ?? $act->price ?? 0), 2),
                ])->values()->all(),
                'total_amount' => $dashDisplayTotal,
                'refunded_amount' => $grpRefundSentAmt,
                'overpaid_amount' => $overpaidAmt,
                'discount_name' => (string) ($b->discount_name ?? ''),
                'discount_amount' => round((float) $sibs->sum(fn($sb) => (float) ($sb->discount_amount ?? 0)), 2),
                'tax_amount' => round((float) $sibs->sum(fn($sb) => (float) ($sb->tax_amount ?? 0)), 2),
                'amount_paid' => $amountReceived,
                'balance_due' => $balanceDue,
                'payment_exists' => (bool) $pay,
                'payment_method' => $pay ? (string) ($paymentMethodNames[$pay->gateway] ?? \Illuminate\Support\Str::headline((string) $pay->gateway)) : '—',
                'payment_status' => $payStateLabel,
                'payment_class' => $payStateClass,
                'payment_plan' => !empty($payMeta['is_downpayment']) ? __('Downpayment') : __('Full payment'),
                'payment_ref' => (string) ($pay?->guestReference() ?: ($pay?->transaction_id ?? '')),
                'payment_proof' => $pay?->proofUrl(),
                'payment_url' => $pay ? route('payments.show', $pay) : route('payments.index'),
                'booking_url' => route('bookings.index', ['search' => $b->reference_no]),
            ];
        }

        $recentUnitIds = $recentBookings->pluck('accommodation_unit_id')->filter()->unique()->values();
        $dashboardUnitDetails = [];
        if ($recentUnitIds->isNotEmpty()) {
            $unitsById = AccommodationUnit::query()->whereIn('id', $recentUnitIds)->get()->keyBy('id');
            $unitBookingsMap = Booking::query()
                ->whereIn('accommodation_unit_id', $recentUnitIds)
                ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
                ->orderBy('check_in_date')
                ->orderBy('id')
                ->get()
                ->groupBy('accommodation_unit_id');

            foreach ($unitsById as $unitId => $unit) {
                $unitBookings = ($unitBookingsMap[$unitId] ?? collect())->map(function (Booking $ub) {
                    $hIn = $hOut = null;
                    if ($ub->isHourly() && $ub->hour_start) {
                        [$hIn, $hOut] = $ub->stayWindow();
                    }

                    return [
                        'ref' => (string) $ub->reference_no,
                        'guest_name' => (string) ($ub->guest_name ?: '—'),
                        'check_in' => ph_date($hIn ?? $ub->checkInDate(), 'm/d/Y'),
                        'check_out' => ph_date($hOut ?? $ub->checkOutDate(), 'm/d/Y'),
                        'time_range' => ($hIn && $hOut) ? (ph_date($hIn, 'g:i A') . ' - ' . ph_date($hOut, 'g:i A')) : null,
                        'stay_type' => $ub->isHourly() ? __('Hourly') : __('Nightly'),
                        'guests_count' => (int) ($ub->guests_count ?? 1),
                        'status_stage' => (string) $ub->displayStage(),
                        'status_label' => (string) __($ub->listStageLabel()),
                        'total_amount' => round((float) $ub->total_amount, 2),
                        'booking_url' => route('bookings.index', ['search' => $ub->reference_no]),
                    ];
                })->values()->all();

                $dashboardUnitDetails[(string) $unitId] = [
                    'id' => $unit->id,
                    'unit_number' => (string) $unit->unit_number,
                    'unit_type' => $unit->unit_type === 'cottage' ? __('Cottage') : __('Room'),
                    'variant_label' => (string) ($unit->variant_label ?: '—'),
                    'status_label' => (string) $unit->statusLabel(),
                    'price_per_night' => round((float) $unit->price_per_night, 2),
                    'hourly_rate' => $unit->allowsHourly() ? round((float) $unit->hourlyRate(), 2) : null,
                    'max_occupancy' => (int) ($unit->max_occupancy ?? 0),
                    'amenities' => is_array($unit->amenities) ? array_values($unit->amenities) : [],
                    'manage_url' => route($unit->unit_type === 'cottage' ? 'accommodations.cottages' : 'accommodations.index', ['unit' => $unit->id]),
                    'bookings' => $unitBookings,
                ];
            }
        }

        $occupancyData = collect(range(0, 6))->map(function (int $ahead) use ($totalUnits) {
            $day = now()->addDays($ahead);

            return [
                'date' => $ahead === 0 ? 'Today' : $day->format('m/d/Y'),
                'utilization' => $totalUnits > 0
                    ? round($this->unitsOccupiedOn($day->toDateString(), $totalUnits) / $totalUnits * 100, 1)
                    : 0,
            ];
        });

        $revenueTrends = collect(range(5, 0))->map(function (int $ago) use ($revenueIn) {
            $month = now()->startOfMonth()->subMonthsNoOverflow($ago);

            return [
                'month' => $month->format('m/Y'),
                'total' => $revenueIn($month->copy()->startOfMonth(), $month->copy()->endOfMonth()),
            ];
        });

        $unitChart = AccommodationUnit::withCount([
            'bookings as upcoming_count' => fn($q) => $q->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_PAID]),
            'bookings as stayed_count' => fn($q) => $q->whereIn('status', [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED]),
            'bookings as cancelled_count' => fn($q) => $q->where('status', Booking::STATUS_CANCELLED),
        ])->get()
            ->sort(fn($a, $b) => ($a->unit_type === 'cottage') <=> ($b->unit_type === 'cottage') ?: strnatcasecmp($a->unit_number, $b->unit_number))
            ->values()
            ->map(fn($unit) => [
                'label' => $unit->unit_number,
                'type' => $unit->unit_type === 'cottage' ? 'cottage' : 'room',
                'variant' => \App\Models\UnitVariant::labelFor($unit->variant),
                'url' => route($unit->unit_type === 'cottage' ? 'accommodations.cottages' : 'accommodations.index', ['unit' => $unit->id], false),
                'upcoming' => (int) $unit->upcoming_count,
                'stayed' => (int) $unit->stayed_count,
                'cancelled' => (int) $unit->cancelled_count,
            ]);

        $ratingDist = Review::query()
            ->where('is_approved', true)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');
        $sentimentData = [];
        foreach ([5, 4, 3, 2, 1] as $stars) {
            $sentimentData[$stars] = (int) ($ratingDist[$stars] ?? 0);
        }
        $reviewCount = array_sum($sentimentData);

        return view('dashboard.index', compact(
            'todayStats',
            'pendingCount',
            'resortCapacity',
            'refundDueCount',
            'refundDueTotal',
            'refundSentCount',
            'refundSentTotal',
            'monthlyRevenue',
            'lastMonthRevenue',
            'toVerifyCount',
            'toVerifyTotal',
            'balanceDueCount',
            'balanceDueTotal',
            'recentBookings',
            'paymentMethodNames',
            'paymentMethodIcons',
            'dashboardBookingDetails',
            'dashboardUnitDetails',
            'occupancyData',
            'revenueTrends',
            'unitChart',
            'sentimentData',
            'reviewCount'
        ));
    }

    private function occupyingQuery(string $date)
    {
        return Booking::query()
            ->where('status', '!=', Booking::STATUS_CANCELLED)
            ->where(function ($stay) use ($date) {
                $stay->occupyingDate($date)
                    ->orWhere(function ($hourly) use ($date) {
                        $hourly->where('stay_type', 'hour')
                            ->whereRaw('date(coalesce(check_in_date, booking_date)) = ?', [$date]);
                    });
            });
    }

    private function staysOn(string $date)
    {
        if (!array_key_exists($date, $this->dashboardStays)) {
            $this->dashboardStays[$date] = $this->occupyingQuery($date)->get([
                'booking_type',
                'admin_approval_status',
                'accommodation_unit_id',
                'guests_count',
            ]);
        }

        return $this->dashboardStays[$date];
    }

    private function unitsOccupiedOn(string $date, int $totalUnits): int
    {
        if ($totalUnits < 1) {
            return 0;
        }

        $stays = $this->staysOn($date);
        $exclusive = $stays->contains(
            fn($booking) =>
                $booking->booking_type === 'special_resort' && $booking->admin_approval_status === 'approved'
        );

        if ($exclusive) {
            return $totalUnits;
        }

        return $stays->pluck('accommodation_unit_id')->filter()->unique()->count();
    }

    // ─── Authentication Logic ─────────────────────────────────

    /**
     * A guest who clicked Book is sent back to that page after they sign in.
     * Only same-site booking paths are accepted.
     */
    protected function safeBookingReturn(?string $target): ?string
    {
        $target = trim((string) $target);
        if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\')) {
            return null;
        }

        $parts = parse_url($target);
        if (!$parts || isset($parts['host']) || isset($parts['scheme'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $allowed = $path === '/booking'
            || $path === '/booking/exclusive'
            || $path === '/rooms'
            || $path === '/cottages'
            || str_starts_with($path, '/stay/');

        return $allowed ? $target : null;
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required|string',
            'portal' => 'nullable|in:admin,client',
        ]);

        // Port 8000 is the client site. Port 8001 is the admin and staff site.
        // Other ports (automated tests) still honor the portal field.
        // Prefer an explicit portal=admin from the staff login form so staff are not
        // rejected when APP_URL points at a public tunnel (HTTPS/443).
        $site = PortalSites::current($request);
        $postedPortal = $request->input('portal');
        if ($site === 'staff' || $postedPortal === 'admin') {
            $request->merge(['portal' => 'admin']);
        } elseif ($site === 'client') {
            $request->merge(['portal' => 'client']);
        }

        // The admin portal is for administrators and staff. The client portal is
        // for guests only. A request with no portal (generic login) accepts any role.
        $portal = in_array($request->input('portal'), ['admin', 'client'], true)
            ? $request->input('portal')
            : null;
        $loginInput = trim($request->input('email'));
        $reject = fn(string $message) => back()
            ->withErrors(['email' => $message])
            ->onlyInput('email', 'portal', 'redirect');

        // Staff may sign in with their Staff ID; everyone else with e-mail.
        $user = User::where(function ($q) use ($loginInput) {
            $q->whereRaw('lower(email) = ?', [mb_strtolower($loginInput)])
                ->orWhereRaw('upper(staff_id) = ?', [mb_strtoupper($loginInput)]);
        })->first();

        // One message for both cases so the page never reveals which accounts exist.
        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            return $reject('Invalid email or password. Please try again.');
        }

        $allowedOnPortal = match ($portal) {
            'admin' => $user->isAdmin() || $user->isStaff(),
            'client' => $user->isTourist(),
            default => true,
        };

        // Same generic message as a bad password so the page never reveals which portal an account belongs to.
        if (!$allowedOnPortal) {
            return $reject('Invalid email or password. Please try again.');
        }

        if (!Auth::attempt(['email' => $user->email, 'password' => $request->input('password')], $request->boolean('remember'))) {
            return $reject('Invalid email or password. Please try again.');
        }

        if ($user->isStaff() && in_array($user->account_status, ['inactive', 'suspended'], true)) {
            Auth::logout();
            return back()
                ->withErrors(['email' => 'Your staff account is currently ' . $user->account_status . '. Please contact the resort administrator.'])
                ->onlyInput('email', 'portal', 'redirect');
        }

        if (!$user->is_active) {
            Auth::logout();
            return back()
                ->withErrors(['email' => 'Your account has been deactivated. Please contact support.'])
                ->onlyInput('email', 'portal', 'redirect');
        }

        $request->session()->regenerate();
        AuditLog::log('user_login', $user);

        if ($user->isAdmin())
            return redirect()->intended(route('admin.dashboard'));
        if ($user->isStaff())
            return redirect()->intended(route('staff.dashboard'));

        $next = $this->safeBookingReturn($request->input('redirect'));
        if ($next) {
            return redirect()->to($next);
        }

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        // Capture the portal the user belongs to BEFORE logging them out
        $isAdminOrStaff = $user && ($user->isAdmin() || $user->isStaff());

        if ($user) {
            AuditLog::log('user_logout', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Redirect each role back to its own site. Tests do not use these ports.
        if (PortalSites::current($request) !== null) {
            if ($isAdminOrStaff) {
                return redirect()->away(PortalSites::staffUrl('/login'));
            }

            return redirect()->away(PortalSites::clientUrl('/'));
        }

        if ($isAdminOrStaff) {
            return redirect()->route('login', ['portal' => 'admin']);
        }

        // Tourists go to the public home/landing page
        return redirect()->route('home');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate(SignupChecks::registrationRules(true) + [
            'avatar' => 'nullable|image|max:2048',
        ]);

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
        }

        $user = User::create([
            'name' => SignupChecks::joinName($request->first_name, $request->middle_name, $request->last_name),
            'email' => strtolower(trim($request->email)),
            'phone' => SignupChecks::normalizePhone($request->phone),
            'password' => Hash::make($request->password),
            'role' => 'tourist',
            'avatar' => $avatarPath,
        ]);

        Auth::login($user);
        AuditLog::log('user_registered', $user);

        $next = $this->safeBookingReturn($request->input('redirect'));

        return redirect()->to($next ?: route('home'))->with('success', 'Welcome to Talisay Beach Resort!');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        Password::sendResetLink($request->only('email'));

        // Same reply whether or not the email has an account, so the page never reveals which accounts exist.
        return back()->with('status', 'If an account uses that email, a password reset link has been sent to it.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'string', 'confirmed', SignupChecks::password()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }

    // ─── Booking Logic ────────────────────────────────────────
    public function bookingsIndex(Request $request)
    {
        // Extensions / Early-Late / Expirations are merged into All bookings.
        $legacySection = (string) $request->query('section', 'all');
        if (in_array($legacySection, ['extensions', 'schedule', 'expirations'], true)) {
            return redirect()->route('bookings.index', array_filter([
                'search' => $request->query('search'),
                'status' => $request->query('status'),
                'type' => $request->query('type'),
                'focus' => $legacySection,
            ]));
        }

        $section = 'all';
        $tabCounts = $this->bookingTabCounts();
        $focus = (string) $request->query('focus', '');
        if (!in_array($focus, ['extensions', 'schedule', 'expirations'], true)) {
            $focus = '';
        }

        $query = Booking::with([
            'user' => fn($q) => $q->withTrashed(),
            'accommodationUnit',
            'activities',
            'payment',
            'guests',
            'extensions' => fn($q) => $q->open()->latest('id'),
            'scheduleRequests' => fn($q) => $q->open()->latest('id'),
            'holds' => fn($q) => $q->where('status', ReservationHold::STATUS_ACTIVE)->orderBy('hold_expiration'),
        ])->leadOnly();

        if ($request->filled('status')) {
            $stage = (string) $request->status;
            if ($stage === 'check_in') {
                return redirect()->route('bookings.checkins', array_filter([
                    'tab' => 'checked_in',
                    'search' => $request->query('search'),
                    'type' => $request->query('type'),
                ]));
            }
            if ($stage === 'check_out') {
                return redirect()->route('bookings.checkins', array_filter([
                    'tab' => 'checked_out',
                    'search' => $request->query('search'),
                    'type' => $request->query('type'),
                ]));
            }
            if (in_array($stage, ['pending', 'waiting', 'no_show', 'cancelled'], true)) {
                $query->listStage($stage);
            } else {
                $query->where('status', $stage);
            }
        } elseif (!$request->filled('today') && !$request->filled('search')) {
            // Checked-in and Checked-out records live on the dedicated Check-In & Out monitoring page.
            $query->whereNotIn('status', [
                Booking::STATUS_CHECKED_IN,
                Booking::STATUS_CHECKED_OUT,
                Booking::STATUS_COMPLETED,
            ]);
        }

        if (in_array($request->query('today'), ['arrivals', 'departures'], true)) {
            $todayFilter = (string) $request->query('today');
            $today = now()->toDateString();
            $stayDate = 'date(coalesce(check_in_date, booking_date))';
            $matchingIds = Booking::query()
                ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED, Booking::STATUS_NO_SHOW])
                ->whereRaw("$stayDate between ? and ?", [now()->subDays(365)->toDateString(), $today])
                ->get()
                ->filter(fn(Booking $b) => $todayFilter === 'arrivals'
                    ? ($b->arrivalAt()->isToday() && !in_array($b->status, [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED], true))
                    : ($b->status === Booking::STATUS_CHECKED_IN && $b->departureAt()->toDateString() <= $today))
                ->pluck('id')
                ->all();
            $query->whereIn('id', $matchingIds !== [] ? $matchingIds : [0]);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('group_reference_no', 'like', "%{$search}%")
                    ->orWhere('guest_name_manual', 'like', "%{$search}%")
                    ->orWhere('guest_contact_manual', 'like', "%{$search}%")
                    ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($request->query('type') === 'exclusive') {
            $query->where('booking_type', 'special_resort');
        } elseif ($request->query('type') === 'hourly') {
            $query->where('stay_type', 'hour')->where('booking_type', '!=', 'special_resort');
        } elseif ($request->query('type') === 'nightly') {
            $query->where('booking_type', '!=', 'special_resort')
                ->where(function ($q) {
                    $q->whereNull('stay_type')->orWhere('stay_type', '!=', 'hour');
                });
        }

        $bookings = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $tourists = User::where('role', 'tourist')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'phone']);
        $accommodationUnits = AccommodationUnit::where('is_available', true)->orderBy('unit_number')->get(['id', 'unit_number', 'unit_type', 'variant', 'price_per_night', 'max_occupancy', 'is_available']);
        $accommodationUnits = AccommodationUnit::where('is_available', true)->orderBy('unit_number')->get([
            'id',
            'unit_number',
            'unit_type',
            'variant',
            'price_per_night',
            'price_per_hour',
            'max_occupancy',
            'max_adults',
            'max_children',
            'extra_guests_allowed',
            'extra_guest_max_age',
            'extra_guest_fee',
            'is_available',
        ]);
        $exclusiveNightlyRate = Cache::remember('exclusive_nightly_rate', 60, fn() => app(BookingService::class)->exclusiveNightlyRate());
        $exclusiveBlockedRanges = Booking::exclusiveBlockedRanges();
        $fullResortRanges = Booking::fullResortRanges();
        $unitBookedRanges = [];
        foreach ($accommodationUnits as $unit) {
            $unitBookedRanges[(string) $unit->id] = Booking::getBookedDateRangesForUnit($unit->id);
        }

        $openExtensions = BookingExtension::query()
            ->open()
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'originalUnit', 'requestedUnit', 'payment'])
            ->latest('id')
            ->limit(12)
            ->get();
        $openSchedule = BookingScheduleRequest::query()
            ->open()
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'unit', 'payment'])
            ->latest('id')
            ->limit(12)
            ->get();
        $activeHolds = ReservationHold::query()
            ->where('status', ReservationHold::STATUS_ACTIVE)
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'booking.payment', 'extension.payment', 'unit'])
            ->orderBy('hold_expiration')
            ->limit(12)
            ->get();

        return view('bookings.index', compact(
            'bookings',
            'tourists',
            'accommodationUnits',
            'exclusiveNightlyRate',
            'exclusiveBlockedRanges',
            'fullResortRanges',
            'unitBookedRanges',
            'section',
            'tabCounts',
            'focus',
            'openExtensions',
            'openSchedule',
            'activeHolds'
        ));
    }

    public function checkInsIndex(Request $request)
    {
        $todayStr = now('Asia/Manila')->toDateString();
        $scope = (string) $request->query('scope', 'all');
        if (!in_array($scope, ['all', 'today', 'date'], true)) {
            $scope = 'all';
        }
        $selectedDate = $scope === 'date' && $request->filled('date')
            ? \Carbon\Carbon::parse($request->query('date'))->toDateString()
            : $todayStr;

        $tab = (string) $request->query('tab', 'all');
        if (!in_array($tab, ['all', 'ready', 'checked_in', 'due_out', 'checked_out'], true)) {
            $tab = 'all';
        }

        $stayStatuses = [
            Booking::STATUS_CHECKED_IN,
            Booking::STATUS_CHECKED_OUT,
            Booking::STATUS_COMPLETED,
        ];

        $readyIds = Booking::query()
            ->leadOnly()
            ->where('status', Booking::STATUS_PAID)
            ->where(function ($q) {
                $q->where('booking_type', '!=', 'special_resort')
                    ->orWhere('admin_approval_status', 'approved');
            })
            ->get()
            ->filter(function (Booking $b) use ($scope, $selectedDate, $todayStr) {
                if ($b->stayHasEnded()) {
                    return false;
                }
                $inStr = $b->checkInDate()->toDateString();
                if ($scope === 'date') {
                    return $inStr === $selectedDate;
                }
                return $inStr <= $todayStr;
            })
            ->pluck('id')
            ->all();

        $applyScope = function ($q) use ($scope, $selectedDate, $stayStatuses, $readyIds) {
            if ($scope === 'today' || $scope === 'date') {
                $q->where(function ($sq) use ($selectedDate, $stayStatuses, $readyIds) {
                    $sq->where(function ($stays) use ($selectedDate, $stayStatuses) {
                        $stays->whereIn('status', $stayStatuses)
                            ->where(function ($inner) use ($selectedDate) {
                                $inner->whereDate('checked_in_at', $selectedDate)
                                    ->orWhereDate('checked_out_at', $selectedDate)
                                    ->orWhere(function ($inHouse) use ($selectedDate) {
                                        $inHouse->where('status', Booking::STATUS_CHECKED_IN)
                                            ->whereDate(DB::raw('coalesce(check_in_date, booking_date)'), '<=', $selectedDate);
                                    });
                            });
                    });
                    if ($readyIds !== []) {
                        $sq->orWhereIn('id', $readyIds);
                    }
                });
            } else {
                $q->where(function ($sq) use ($stayStatuses, $readyIds) {
                    $sq->whereIn('status', $stayStatuses);
                    if ($readyIds !== []) {
                        $sq->orWhereIn('id', $readyIds);
                    }
                });
            }
        };

        $dueOutIds = Booking::query()
            ->leadOnly()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->get()
            ->filter(fn(Booking $b) => $b->departureAt()->toDateString() <= $selectedDate)
            ->pluck('id')
            ->all();

        $baseQuery = Booking::query()->leadOnly();
        $applyScope($baseQuery);

        $tabCounts = [
            'all' => (clone $baseQuery)->count(),
            'ready' => count($readyIds),
            'checked_in' => (clone $baseQuery)->where('status', Booking::STATUS_CHECKED_IN)->count(),
            'due_out' => (clone $baseQuery)->where('status', Booking::STATUS_CHECKED_IN)->whereIn('id', $dueOutIds !== [] ? $dueOutIds : [0])->count(),
            'checked_out' => (clone $baseQuery)->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])->count(),
        ];

        $inHouseLeads = Booking::leadOnly()->where('status', Booking::STATUS_CHECKED_IN)->get();
        $inHouseBookedTotal = (int) $inHouseLeads->sum(fn($b) => $b->groupGuestsCount());
        $inHouseArrivedTotal = 0;
        $hasPartialManifestArrival = false;
        foreach ($inHouseLeads as $inLead) {
            $bookedCnt = (int) $inLead->groupGuestsCount();
            if (\App\Models\BookingGuest::ready()) {
                $sibIds = $inLead->groupSiblings()->pluck('id')->all();
                $manifestGuests = \App\Models\BookingGuest::whereIn('booking_id', $sibIds)->get(['id', 'checked_in_at']);
                if ($manifestGuests->isNotEmpty()) {
                    $arrivedCnt = $manifestGuests->whereNotNull('checked_in_at')->count();
                    if ($arrivedCnt > 0) {
                        $inHouseArrivedTotal += $arrivedCnt;
                        if ($arrivedCnt < $bookedCnt) {
                            $hasPartialManifestArrival = true;
                        }
                        continue;
                    }
                }
            }
            $inHouseArrivedTotal += $bookedCnt;
        }
        $kpi = [
            'in_house' => $inHouseLeads->count(),
            'in_house_guests' => $inHouseArrivedTotal,
            'in_house_guests_booked' => $inHouseBookedTotal,
            'in_house_partial_arrival' => $hasPartialManifestArrival,
            'ready_to_checkin' => count($readyIds),
            'checked_in_date' => Booking::leadOnly()->whereDate('checked_in_at', $selectedDate)->count(),
            'due_out' => count($dueOutIds),
            'checked_out_date' => Booking::leadOnly()->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])
                ->whereDate('checked_out_at', $selectedDate)
                ->count(),
            'total_checked_out' => Booking::leadOnly()->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])->count(),
            'resort_capacity' => (int) (\App\Models\SystemSetting::where('key', 'daily_resort_capacity')->value('value') ?? 300),
        ];

        $query = Booking::with([
            'user' => fn($q) => $q->withTrashed(),
            'accommodationUnit',
            'payment',
            'checkedInBy',
            'checkedOutBy',
            'activities',
        ])->leadOnly();

        $applyScope($query);

        if ($tab === 'ready') {
            $query->whereIn('id', $readyIds !== [] ? $readyIds : [0]);
        } elseif ($tab === 'checked_in') {
            $query->where('status', Booking::STATUS_CHECKED_IN);
        } elseif ($tab === 'due_out') {
            $query->where('status', Booking::STATUS_CHECKED_IN)
                ->whereIn('id', $dueOutIds !== [] ? $dueOutIds : [0]);
        } elseif ($tab === 'checked_out') {
            $query->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED]);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('group_reference_no', 'like', "%{$search}%")
                    ->orWhere('guest_name_manual', 'like', "%{$search}%")
                    ->orWhere('guest_contact_manual', 'like', "%{$search}%")
                    ->orWhereHas('user', fn($uq) => $uq->withTrashed()->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('accommodationUnit', fn($aq) => $aq->where('unit_number', 'like', "%{$search}%"));
            });
        }

        if ($request->query('type') === 'exclusive') {
            $query->where('booking_type', 'special_resort');
        } elseif ($request->query('type') === 'hourly') {
            $query->where('stay_type', 'hour')->where('booking_type', '!=', 'special_resort');
        } elseif ($request->query('type') === 'nightly') {
            $query->where('booking_type', '!=', 'special_resort')
                ->where(fn($q) => $q->whereNull('stay_type')->orWhere('stay_type', '!=', 'hour'));
        }

        $bookings = $query
            ->orderByRaw('COALESCE(checked_out_at, checked_in_at, updated_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(8)
            ->withQueryString();

        return view('bookings.checkins', compact(
            'bookings',
            'scope',
            'selectedDate',
            'todayStr',
            'tab',
            'tabCounts',
            'kpi',
            'dueOutIds',
            'readyIds'
        ));
    }

    /** Open-queue badges for Bookings tabs (short cache so tab switches stay snappy). */
    private function bookingTabCounts(): array
    {
        return Cache::remember('bookings.tab_counts', 20, function () {
            $near = now()->addMinutes(max(5, \App\Support\BookingRules::expirationReminderMinutes()));

            return [
                'extensions' => BookingExtension::query()->open()->count(),
                'schedule' => BookingScheduleRequest::query()->open()->count(),
                'expirations' => ReservationHold::query()
                    ->where('status', ReservationHold::STATUS_ACTIVE)
                    ->whereBetween('hold_expiration', [now(), $near])
                    ->count(),
            ];
        });
    }

    private function bookingsSectionExtensions(Request $request, string $section, array $tabCounts)
    {
        $status = $request->string('status')->toString();
        $query = BookingExtension::query()
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'originalUnit', 'requestedUnit', 'payment', 'approver'])
            ->latest('id');

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $extensions = $query->paginate(20)->withQueryString();
        $statusCounts = Cache::remember('bookings.extension_status_counts', 20, fn() => BookingExtension::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status'));

        return view('bookings.index', compact('extensions', 'status', 'statusCounts', 'section', 'tabCounts'));
    }

    private function bookingsSectionSchedule(Request $request, string $section, array $tabCounts)
    {
        $status = $request->string('status')->toString();
        $type = $request->string('type')->toString();
        $query = BookingScheduleRequest::query()
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'unit', 'payment', 'approver'])
            ->latest('id');

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }
        if (in_array($type, [BookingScheduleRequest::TYPE_EARLY_CHECK_IN, BookingScheduleRequest::TYPE_LATE_CHECK_OUT], true)) {
            $query->where('request_type', $type);
        }

        $requests = $query->paginate(20)->withQueryString();
        $statusCounts = Cache::remember('bookings.schedule_status_counts', 20, fn() => BookingScheduleRequest::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status'));

        return view('bookings.index', compact('requests', 'status', 'type', 'statusCounts', 'section', 'tabCounts'));
    }

    private function bookingsSectionExpirations(Request $request, string $section, array $tabCounts)
    {
        $holds = ReservationHold::query()
            ->with(['booking.user' => fn($q) => $q->withTrashed(), 'booking.payment', 'extension.payment', 'unit'])
            ->where(function ($q) {
                $q->where('status', ReservationHold::STATUS_ACTIVE)
                    ->orWhere('updated_at', '>=', now()->subDays(7));
            })
            ->latest('id')
            ->limit(40)
            ->get();

        $events = ExpirationEvent::query()
            ->with(['booking', 'extension'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('bookings.index', compact('holds', 'events', 'section', 'tabCounts'));
    }

    private function walkInGuestRules(): array
    {
        return [
            'first_name' => ['exclude_unless:guest_type,walk_in', ...SignupChecks::namePartRules('first name', true, true)],
            'middle_name' => ['exclude_unless:guest_type,walk_in', ...SignupChecks::namePartRules('middle name', false, true)],
            'last_name' => ['exclude_unless:guest_type,walk_in', ...SignupChecks::namePartRules('last name', true, true)],
            'guest_phone' => ['exclude_unless:guest_type,walk_in', 'bail', 'nullable', 'required_without:guest_email', 'regex:/^[0-9+()\-\s]{7,20}$/', new \App\Rules\PhoneNumber],
            'guest_email' => ['exclude_unless:guest_type,walk_in', 'bail', 'nullable', 'required_without:guest_phone', 'email', 'max:120', SignupChecks::emailCheck(null, true)],
        ];
    }

    private function walkInGuestMessages(): array
    {
        return [
            'guest_phone.required_without' => 'Enter a contact number or an email address.',
            'guest_email.required_without' => 'Enter a contact number or an email address.',
            'guest_phone.regex' => 'Enter a valid contact number.',
        ];
    }

    /** @return array{0: string, 1: string} full name and contact for a walk-in guest */
    private function walkInGuestDetails(Request $request): array
    {
        $join = fn(array $parts, string $glue) => collect($parts)
            ->map(fn($part) => trim((string) $part))->filter()->implode($glue);

        return [
            $join([$request->first_name, $request->middle_name, $request->last_name], ' '),
            $join([$request->guest_phone, $request->guest_email], ' · '),
        ];
    }

    /**
     * Units that cannot be booked for the requested stay, keyed by unit id with a short reason.
     */
    public function manualUnitAvailability(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'check_out' => 'nullable|date',
            'stay_type' => 'nullable|in:night,hour',
            'hour_start' => 'nullable|date_format:H:i',
            'hours' => 'nullable|integer|min:1|max:12',
        ]);

        $hourly = ($data['stay_type'] ?? 'night') === 'hour' && !empty($data['hour_start']);
        $hours = $hourly ? (int) ($data['hours'] ?? 1) : null;

        if ($hourly) {
            $startAt = \Carbon\Carbon::parse(\Carbon\Carbon::parse($data['date'])->format('Y-m-d') . ' ' . $data['hour_start']);
            $endAt = $startAt->copy()->addHours($hours);
            $checkOutDay = $endAt->copy()->startOfDay();
            if ($endAt->gt($checkOutDay)) {
                $checkOutDay->addDay();
            }
            [$checkIn, $checkOut] = [$startAt->format('Y-m-d'), $checkOutDay->format('Y-m-d')];
        } else {
            [$checkIn, $checkOut] = Booking::normaliseStay($data['date'], $data['check_out'] ?? null);
        }

        $unavailable = [];
        $holds = [];
        foreach (AccommodationUnit::where('is_available', true)->get(['id', 'unit_type']) as $unit) {
            if ($hourly && !$unit->allowsHourly()) {
                $unavailable[$unit->id] = 'Nights only';
                continue;
            }
            $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, null, $hourly ? $data['hour_start'] : null, $hours);
            if ($conflict) {
                $unavailable[$unit->id] = $conflict->booking_type === 'special_resort'
                    ? 'Exclusive booking'
                    : ($conflict->isHourly() && $conflict->time_slot
                        ? 'Booked ' . trim(preg_replace('/\s*\(.*\)$/', '', $conflict->time_slot))
                        : 'Booked');
                continue;
            }

            if (!$hourly && BookingExtension::holdingUnit((int) $unit->id, $checkIn, $checkOut)->exists()) {
                $unavailable[$unit->id] = 'Extension hold';
                $holds[$unit->id] = 'extension_hold';
            }
        }

        return response()->json([
            'unavailable' => (object) $unavailable,
            'holds' => (object) $holds,
        ]);
    }

    public function manualBookingStore(Request $request)
    {
        $request->validate([
            'guest_type' => 'required|in:registered,walk_in',
            'user_id' => 'bail|required_if:guest_type,registered|nullable|integer|exists:users,id',
            ...$this->walkInGuestRules(),
            'accommodation_unit_id' => 'bail|required_without:accommodation_unit_ids|nullable|integer|exists:accommodation_units,id',
            'accommodation_unit_ids' => 'required_without:accommodation_unit_id|array|min:1|max:20',
            'accommodation_unit_ids.*' => 'bail|integer|distinct|exists:accommodation_units,id',
            'booking_date' => 'required|date|before_or_equal:' . \App\Support\BookingRules::maxBookingDateString(),
            'stay_type' => 'nullable|in:night,hour',
            'check_out_date' => 'nullable|date|after:booking_date|before_or_equal:' . \App\Support\BookingRules::maxBookingDateString(),
            'check_in_time' => 'nullable|date_format:H:i',
            'hour_start' => 'required_if:stay_type,hour|nullable|date_format:H:i',
            'hours_count' => 'required_if:stay_type,hour|nullable|integer|min:1|max:12',
            'adults' => 'nullable|integer|min:1|max:200',
            'children' => 'nullable|integer|min:0|max:200',
            'guests_count' => 'nullable|integer|min:1|max:200',
            'payment_method' => PaymentMethod::methodRule(true, true),
            'manual_payment_plan' => 'nullable|in:full,partial,pay_later',
            'manual_amount_paid' => 'nullable|numeric|min:0|max:10000000',
            'cash_tendered' => 'nullable|numeric|min:0|max:10000000',
            'payment_reference' => 'nullable|string|max:120',
            'card_last_four' => 'nullable|digits:4',
            'payment_proof' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'discount_id' => 'nullable|integer|exists:discounts,id',
            'special_requests' => 'nullable|string|max:1000',
            'check_in_now' => 'nullable|boolean',
            'activity_ids' => 'nullable|array|max:12',
            'activity_ids.*' => 'bail|integer|exists:resort_activities,id',
            'activity_people' => 'nullable|array|max:12',
            'activity_people.*' => 'nullable|integer|min:1|max:500',
            'guests' => 'nullable|array|max:100',
            'guests.*.first_name' => 'nullable|string|max:80',
            'guests.*.middle_name' => 'nullable|string|max:80',
            'guests.*.last_name' => 'nullable|string|max:80',
            'guests.*.age' => 'nullable|integer|min:0|max:120',
            'guests.*.discount_id' => 'nullable|integer|exists:discounts,id',
            'guests.*.id_number' => 'nullable|string|max:80',
            'guests.*.proof_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'guests.*.verified_in_person' => 'nullable|boolean',
        ], $this->walkInGuestMessages() + [
                'accommodation_unit_ids.required_without' => 'Choose at least one room or cottage.',
                'accommodation_unit_ids.*.distinct' => 'The same room or cottage was chosen twice.',
            ]);

        [$manualManifest, $manualClaims] = $this->extractManualGuestManifest($request);

        $paymentProofPath = null;
        if ($request->hasFile('payment_proof')) {
            $paymentProofPath = $request->file('payment_proof')->store('payment-proofs', 'public');
        }

        $manualPaymentPlan = (string) $request->input('manual_payment_plan', 'full');
        if ($manualPaymentPlan === 'partial') {
            $paidInput = (float) ($request->input('manual_amount_paid') ?? 0);
            if ($paidInput <= 0) {
                return back()->withErrors(['manual_amount_paid' => 'Enter the amount paid by the guest (greater than ₱0), or choose Full Payment / Pay Later.'])->withInput();
            }
        }

        $unitIds = collect($request->input('accommodation_unit_ids', []))
            ->whenEmpty(fn($ids) => $ids->push($request->accommodation_unit_id))
            ->map(fn($id) => (int) $id)->unique()->values();
        $units = AccommodationUnit::whereIn('id', $unitIds)->get()->sortBy(fn($u) => $unitIds->search($u->id))->values();

        // Validate reservation-wide promotion eligibility early & prevent overlapping discounts
        $manualPromoDiscountId = $request->filled('discount_id') ? (int) $request->input('discount_id') : null;
        if ($manualPromoDiscountId && \App\Models\Discount::ready()) {
            $promoModel = \App\Models\Discount::find($manualPromoDiscountId);
            if (! $promoModel) {
                return back()->withErrors(['discount_id' => 'Selected promotion was not found.'])->withInput();
            }
            if (! $promoModel->isReservationPromotion()) {
                return back()->withErrors([
                    'discount_id' => "{$promoModel->name} belongs under Guest Classification (Guest List) rather than Reservation Promotions.",
                ])->withInput();
            }

            $hourlyCalc = $request->input('stay_type') === 'hour';
            $hoursCalc = $hourlyCalc ? max(1, (int) $request->input('hours_count', 1)) : 0;
            $nightsCalc = 1;
            if (! $hourlyCalc && $request->filled('booking_date')) {
                [, , $nightsCalc] = Booking::normaliseStay((string) $request->input('booking_date'), $request->input('check_out_date'));
            }
            $roomSub = 0.0;
            $cottageSub = 0.0;
            $unitTypes = [];
            foreach ($units as $u) {
                $unitTypes[] = (string) $u->unit_type;
                $uSub = $hourlyCalc
                    ? round($u->hourlyRate() * $hoursCalc, 2)
                    : round((float) $u->price_per_night * max(1, $nightsCalc), 2);
                if ($u->unit_type === 'cottage') {
                    $cottageSub += $uSub;
                } else {
                    $roomSub += $uSub;
                }
            }
            $actTotal = 0.0;
            $actIds = array_values(array_filter(array_map('intval', (array) $request->input('activity_ids', []))));
            if ($actIds !== []) {
                $actPeople = (array) $request->input('activity_people', []);
                foreach (\App\Models\ResortActivity::whereIn('id', $actIds)->get() as $act) {
                    $actTotal += round((float) $act->price * max(1, (int) ($actPeople[$act->id] ?? 1)), 2);
                }
            }
            $guestClaimIds = collect($manualClaims)->pluck('discount_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
            $guestDiscounts = $guestClaimIds !== [] ? \App\Models\Discount::whereIn('id', $guestClaimIds)->get()->all() : [];

            $elig = $promoModel->evaluatePromotionEligibility([
                'unit_types' => $unitTypes,
                'room_subtotal' => round($roomSub, 2),
                'cottage_subtotal' => round($cottageSub, 2),
                'activity_total' => round($actTotal, 2),
                'gross_subtotal' => round($roomSub + $cottageSub + $actTotal, 2),
                'guest_discounts' => $guestDiscounts,
            ]);
            if (! $elig['eligible']) {
                return back()->withErrors(['discount_id' => $elig['reason'] ?: "{$promoModel->name} cannot be applied to this booking."])->withInput();
            }
        }

        // Prefer explicit adults/children; fall back to guests_count for older desk clients/tests.
        $adults = (int) ($request->input('adults') ?: $request->input('guests_count') ?: 1);
        $children = (int) ($request->input('children') ?: 0);
        if ($adults < 1) {
            return back()->withErrors(['adults' => 'Enter how many adults.'])->withInput();
        }
        $guestTotal = max(1, $adults + $children);
        $request->merge(['guests_count' => $guestTotal, 'adults' => $adults, 'children' => $children]);

        $isRegistered = $request->guest_type === 'registered';
        $hourly = $request->input('stay_type') === 'hour';
        [$walkInName, $walkInContact] = $this->walkInGuestDetails($request);

        $effectiveCheckInTime = null;
        $effectiveCheckOutTime = null;
        if (!$hourly && $request->filled('check_in_time')) {
            $effectiveCheckInTime = (string) $request->input('check_in_time');
            $stdInClock = \App\Support\BookingRules::checkInTime();
            $stdOutClock = \App\Support\BookingRules::checkOutTime();
            if ($effectiveCheckInTime === $stdInClock) {
                $effectiveCheckOutTime = $stdOutClock;
            } else {
                [$inH, $inM] = array_map('intval', explode(':', $effectiveCheckInTime));
                [$stdInH, $stdInM] = array_map('intval', explode(':', $stdInClock));
                [$stdOutH, $stdOutM] = array_map('intval', explode(':', $stdOutClock));
                $stdNightMins = (24 * 60) - ($stdInH * 60 + $stdInM) + ($stdOutH * 60 + $stdOutM);
                if ($stdNightMins <= 0 || $stdNightMins > 24 * 60) {
                    $stdNightMins = 22 * 60;
                }
                $outTotalMins = (($inH * 60 + $inM) + $stdNightMins) % (24 * 60);
                $effectiveCheckOutTime = sprintf('%02d:%02d', intdiv($outTotalMins, 60), $outTotalMins % 60);
            }
        }

        $checkInNow = $request->boolean('check_in_now')
            && \Carbon\Carbon::parse($request->booking_date)->startOfDay()->lte(now('Asia/Manila')->startOfDay());
        $initialStatus = $checkInNow ? Booking::STATUS_CHECKED_IN : Booking::STATUS_PAID;

        try {
            $bookings = app(BookingService::class)->createGroup($units->all(), [
                'check_in' => $request->booking_date,
                'check_out' => $hourly ? null : $request->check_out_date,
                'stay_type' => $hourly ? 'hour' : 'night',
                'effective_check_in_time' => $effectiveCheckInTime,
                'effective_check_out_time' => $effectiveCheckOutTime,
                'hour_start' => $hourly ? $request->hour_start : null,
                'hours_count' => $hourly ? (int) $request->hours_count : null,
                'guests_count' => $guestTotal,
                'adults' => $adults,
                'children' => $children,
                'user_id' => $isRegistered ? $request->user_id : null,
                'guest_name_manual' => $isRegistered ? null : $walkInName,
                'guest_contact_manual' => $isRegistered ? null : $walkInContact,
                'special_requests' => $request->special_requests,
                'activity_ids' => $request->input('activity_ids', []),
                'activity_people' => $request->input('activity_people', []),
                'status' => $initialStatus,
                'booking_source' => 'manual',
                'payment_method' => $request->payment_method,
                'manual_payment_plan' => $manualPaymentPlan,
                'manual_amount_paid' => $request->input('manual_amount_paid'),
                'cash_tendered' => $request->input('cash_tendered'),
                'payment_reference' => $request->input('payment_reference'),
                'card_last_four' => $request->input('card_last_four'),
                'payment_proof_path' => $paymentProofPath,
                'discount_id' => $manualClaims !== [] ? null : ($request->input('discount_id') ?: null),
                'guest_manifest' => $manualManifest,
                'discount_claims' => $manualClaims,
                'created_by' => Auth::id(),
            ]);
        } catch (BookingConflictException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $bookings = collect($bookings);
        foreach ($bookings as $i => $booking) {
            AuditLog::log('manual_booking_created', $booking, null, [
                'created_by' => Auth::id(),
                'guest_type' => $request->guest_type,
                'booking' => $booking->toArray(),
            ]);

            if ($booking->user_id) {
                \App\Models\NotificationModel::notifyUser(
                    $booking->user_id,
                    'booking',
                    'Reservation Created by Front Desk',
                    "A reservation for {$units[$i]->unit_number} ({$booking->reference_no}) was created for you by our resort staff.",
                    ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
                );
            }
        }

        $first = $bookings->first();
        $checkedInNote = $checkInNow ? ' Guest is now Checked-in (visible on Check-In & Out).' : '';
        $message = $bookings->count() === 1
            ? "Manual booking {$first->reference_no} created successfully for {$first->guest_name}.{$checkedInNote}"
            : "{$bookings->count()} manual bookings created for {$first->guest_name}: "
            . $bookings->map(fn($b, $i) => "{$units[$i]->unit_number} ({$b->reference_no})")->implode(', ') . ".{$checkedInNote}";

        return redirect()->route('bookings.index')
            ->with('success', $message)
            ->with('manual_created_booking', [
                'id' => $first->id,
                'ref' => $first->reference_no,
                'payment_id' => $first->payment?->id,
                'guest' => $first->guest_name,
                'is_today' => $first->checkInDate()->lte(now('Asia/Manila')->startOfDay()),
            ]);
    }

    /**
     * Extract optional per-guest roster and individual discount claims from Manual Booking.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function extractManualGuestManifest(Request $request): array
    {
        $rawGuests = $request->input('guests', []);
        if (!is_array($rawGuests) || $rawGuests === []) {
            return [[], []];
        }

        $manifest = [];
        $claims = [];
        $seenIdNumbers = [];
        $guestNumber = 0;

        foreach ($rawGuests as $idx => $gRow) {
            if (!is_array($gRow)) {
                continue;
            }
            $first = trim((string) ($gRow['first_name'] ?? ''));
            $middle = trim((string) ($gRow['middle_name'] ?? ''));
            $last = trim((string) ($gRow['last_name'] ?? ''));
            $ageRaw = $gRow['age'] ?? null;
            $age = ($ageRaw !== null && $ageRaw !== '') ? (int) $ageRaw : null;
            $discId = !empty($gRow['discount_id']) ? (int) $gRow['discount_id'] : null;
            $idNum = trim((string) ($gRow['id_number'] ?? ''));
            $proofFile = $request->file("guests.{$idx}.proof_image");
            $verifiedInPerson = array_key_exists('verified_in_person', $gRow)
                ? filter_var($gRow['verified_in_person'], FILTER_VALIDATE_BOOLEAN)
                : true;

            if ($first === '' && $last === '' && $age === null && $discId === null) {
                continue;
            }

            $guestNumber++;
            $displayIdx = $guestNumber;
            $category = \App\Models\BookingGuest::categoryForAge($age);

            if ($discId && \App\Models\Discount::ready()) {
                $discModel = \App\Models\Discount::find($discId);
                if ($discModel && $discModel->isCurrentlyValid()) {
                    if (! $discModel->isGuestClassificationDiscount()) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.discount_id" => "{$discModel->name} is a reservation-wide promotion. Select it under Reservation Promotions instead of Guest Classification.",
                        ]);
                    }
                    if ($category === \App\Models\BookingGuest::CATEGORY_INFANT_FREE) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.discount_id" => "Guest #{$displayIdx} is aged 2 or below (already free of charge) and does not need a discount.",
                        ]);
                    }
                    if (str_contains(strtolower($discModel->name), 'senior') && $age !== null && $age < 60) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "guests.{$idx}.age" => "Guest #{$displayIdx}: Senior Citizen discount requires age 60 or above.",
                        ]);
                    }
                    if ($idNum !== '') {
                        $normNum = strtoupper($idNum);
                        if (isset($seenIdNumbers[$normNum])) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "guests.{$idx}.id_number" => "Guest #{$displayIdx}: Duplicate ID number ({$idNum}). Each guest may only claim one discount.",
                            ]);
                        }
                        $seenIdNumbers[$normNum] = true;
                    }
                    $proofPath = $proofFile ? $proofFile->store('discount-proofs', 'public') : null;
                    $fullName = trim(collect([$first, $middle, $last])->filter()->implode(' ')) ?: "Guest #{$displayIdx}";
                    $claims[] = [
                        'discount_id' => $discModel->id,
                        'holder_name' => $fullName,
                        'id_number' => $idNum,
                        'proof_path' => $proofPath,
                        'guest_index' => $displayIdx,
                        'verified_in_person' => $verifiedInPerson,
                    ];
                }
            }

            $manifest[] = [
                'guest_index' => $displayIdx,
                'is_primary' => $displayIdx === 1,
                'first_name' => $first !== '' ? $first : 'Guest',
                'middle_name' => $middle !== '' ? $middle : null,
                'last_name' => $last !== '' ? $last : "#{$displayIdx}",
                'age' => $age,
                'guest_category' => $category,
                'discount_id' => $discId,
                'id_number' => $idNum !== '' ? $idNum : null,
            ];
        }

        return [$manifest, $claims];
    }

    public function recordBookingPayment(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(PaymentMethod::labels()))],
            'reference' => 'nullable|string|max:100',
        ], [
            'amount.required' => 'Enter the amount paid.',
            'amount.min' => 'The payment amount must be more than ₱0.',
            'method.in' => 'Choose a valid payment method.',
        ]);

        try {
            $payment = app(BookingService::class)->recordPayment(
                $booking,
                (float) $data['amount'],
                $data['method'],
                $data['reference'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $freshBooking = $payment->booking->fresh(['payment']);
        $payLabel = $freshBooking->paymentStatusLabel();
        $left = $freshBooking->balanceDue();

        return back()->with('success', '₱' . number_format((float) $data['amount'], 2) . ' recorded for ' . $freshBooking->reference_no
            . '. Payment status is now ' . $payLabel . '.'
            . ($left > 0 ? ' Remaining balance: ₱' . number_format($left, 2) . '.' : ''));
    }

    public function checkInBooking(Request $request, Booking $booking)
    {
        try {
            $fresh = app(BookingService::class)->changeStatus($booking, Booking::STATUS_CHECKED_IN, [
                'audit_action' => 'booking_checked_in_by_staff',
                'allow_dirty_checkin' => $request->boolean('allow_dirty_checkin'),
                'override_reason' => trim((string) $request->input('override_reason', '')),
            ]);
            app(BookingService::class)->notifyGuestOfStatus($fresh);
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Booking {$fresh->reference_no} is now Checked-in.");
    }

    public function checkOutBooking(Request $request, Booking $booking)
    {
        try {
            $fresh = app(BookingService::class)->changeStatus($booking, Booking::STATUS_CHECKED_OUT, [
                'audit_action' => 'booking_checked_out_by_staff',
                'allow_unpaid_checkout' => $request->boolean('allow_unpaid_checkout'),
                'override_reason' => trim((string) $request->input('override_reason', '')),
            ]);
            app(BookingService::class)->notifyGuestOfStatus($fresh);
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Booking {$fresh->reference_no} is now Checked-out.");
    }

    public function verifyBookingDiscount(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'note' => 'nullable|string|max:300',
        ]);

        try {
            $fresh = app(BookingService::class)->verifyDiscount(
                $booking,
                $data['decision'],
                $data['note'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = $data['decision'] === 'approved'
            ? "Discount ID approved for {$fresh->reference_no}."
            . ((float) $fresh->discount_amount > 0
                ? ' Discount of ₱' . number_format((float) $fresh->discount_amount, 2) . ' applied — new total: ₱' . number_format((float) $fresh->total_amount, 2) . '.'
                : ' You can now record payment or check the guest in.')
            : "Discount ID rejected for {$fresh->reference_no}. Booking total remains ₱" . number_format((float) $fresh->total_amount, 2) . '.';

        return back()->with('success', $msg);
    }

    public function previewDiscountClaim(Request $request, Booking $booking, \App\Models\BookingDiscountClaim $claim)
    {
        if ((int) $claim->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $data = $request->validate([
            'qualifying_amount_centavos' => 'nullable|integer|min:1',
        ]);

        try {
            $preview = app(\App\Services\Pricing\DiscountClaimPricing::class)->previewApproval(
                $booking,
                $claim,
                isset($data['qualifying_amount_centavos']) ? (int) $data['qualifying_amount_centavos'] : null
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['qualifying_amount_centavos' => [$e->getMessage()]],
            ], 422);
        }

        return response()->json(['preview' => $preview]);
    }

    public function verifyDiscountClaim(Request $request, Booking $booking, \App\Models\BookingDiscountClaim $claim)
    {
        if ((int) $claim->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $isReject = $request->input('decision') === 'rejected';
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'note' => $isReject ? 'required|string|min:3|max:300' : 'nullable|string|max:300',
            'qualifying_amount_centavos' => 'nullable|integer|min:1',
        ], [
            'note.required' => 'Please enter a reason for declining this discount.',
            'note.min' => 'Decline reason must be at least 3 characters.',
        ]);

        // For single-occupancy fully qualifying bookings, always calculate automatically on the full qualifying charge.
        $qualifyingCentavos = ((int) ($booking->guests_count ?? 1) > 1 && isset($data['qualifying_amount_centavos']))
            ? (int) $data['qualifying_amount_centavos']
            : null;

        try {
            $fresh = app(BookingService::class)->verifyDiscountClaim(
                $claim,
                $data['decision'],
                $data['note'] ?? null,
                $request->user(),
                $qualifyingCentavos
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage(), 'errors' => ['qualifying_amount_centavos' => [$e->getMessage()]]], 422)
                : back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json($fresh->financialSummary());
        }

        $msg = $data['decision'] === 'approved'
            ? "{$claim->discount_name} for {$claim->holder_name} approved on {$fresh->reference_no}. Updated booking total: ₱"
            . number_format((float) $fresh->total_amount, 2) . '.'
            : "{$claim->discount_name} for {$claim->holder_name} declined on {$fresh->reference_no}. Updated booking total: ₱"
            . number_format((float) $fresh->total_amount, 2) . '.';

        return back()->with('success', $msg);
    }

    public function approveAllDiscountClaims(Request $request, Booking $booking)
    {
        try {
            $fresh = app(BookingService::class)->approveAllDiscountClaims($booking, $request->user());
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            "All pending discount IDs approved for {$fresh->reference_no}. Total discounts: ₱"
            . number_format((float) $fresh->discount_amount, 2)
            . ' — updated booking total: ₱' . number_format((float) $fresh->total_amount, 2) . '.'
        );
    }

    public function cancelBookingAction(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'cancellation_reason' => 'required|string|min:3|max:300',
        ], [
            'cancellation_reason.required' => 'Please enter a reason for cancelling this booking.',
            'cancellation_reason.min' => 'Cancellation reason must be at least 3 characters.',
        ]);

        try {
            $fresh = app(BookingService::class)->cancel(
                $booking,
                trim($data['cancellation_reason']),
                'booking_cancelled_by_staff'
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $refundMsg = app(BookingService::class)->describeCancellation($fresh);

        return back()->with('success', "Booking {$fresh->reference_no} has been cancelled and the guest was notified. {$refundMsg}");
    }

    public function updateBookingStatus(Request $request, Booking $booking)
    {
        $request->validate([
            'status' => 'required|in:' . implode(',', Booking::STATUSES),
            'cancellation_reason' => 'required_if:status,cancelled|nullable|string|max:255',
        ]);

        try {
            app(BookingService::class)->changeStatus($booking, $request->status, [
                'reason' => $request->cancellation_reason,
                'allow_unpaid_checkout' => $request->boolean('allow_unpaid_checkout'),
                'allow_dirty_checkin' => $request->boolean('allow_dirty_checkin'),
                'override_reason' => trim((string) $request->input('override_reason', '')),
            ]);
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        } catch (BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $booking = $booking->fresh();
        app(BookingService::class)->notifyGuestOfStatus($booking);

        $message = 'Booking status updated successfully.';
        if ($booking->status === Booking::STATUS_CANCELLED) {
            $message .= ' ' . app(BookingService::class)->describeCancellation($booking);
        }

        return back()->with('success', $message);
    }

    public function approveSpecialResortBooking(Request $request, Booking $booking)
    {
        try {
            $booking = app(BookingService::class)->approveSpecial($booking, Auth::id());
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($booking->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Special Resort Booking Approved',
                "Your exclusive full-resort booking ({$booking->reference_no}) has been approved. We look forward to hosting your event.",
                ['booking_id' => $booking->id]
            );
        }

        return back()->with('success', "Special full-resort booking {$booking->reference_no} has been approved. Resort inventory is locked for the selected dates.");
    }

    public function rejectSpecialResortBooking(Request $request, Booking $booking)
    {
        $request->validate(['reason' => 'nullable|string|max:255']);
        $reason = $request->filled('reason')
            ? trim($request->input('reason'))
            : 'Special resort booking request was declined by management.';

        try {
            $booking = app(BookingService::class)->rejectSpecial($booking, Auth::id(), $reason);
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($booking->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Special Resort Booking Update',
                "Your special full-resort booking ({$booking->reference_no}) could not be accommodated: {$reason}",
                ['booking_id' => $booking->id]
            );
        }

        return back()->with('success', "Special booking {$booking->reference_no} has been rejected.");
    }

    public function storeExclusiveBooking(Request $request)
    {
        $request->validate([
            'guest_type' => 'required|in:registered,walk_in',
            'user_id' => 'bail|required_if:guest_type,registered|nullable|integer|exists:users,id',
            ...$this->walkInGuestRules(),
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
            'guests_count' => 'required|integer|min:1|max:' . \App\Models\CapacitySchedule::visitorCap(),
            'payment_method' => PaymentMethod::methodRule(true, true),
            'occasion' => [
                'required',
                'string',
                'max:120',
                function ($attribute, $value, $fail) {
                    if (!in_array($value, Booking::occasions(), true)) {
                        $fail('Choose an occasion from the list.');
                    }
                }
            ],
            'special_requests' => 'nullable|string|max:1000',
        ], $this->walkInGuestMessages());

        $isRegistered = $request->guest_type === 'registered';
        [$walkInName, $walkInContact] = $this->walkInGuestDetails($request);
        $details = trim((string) $request->special_requests);
        $notes = 'Occasion: ' . $request->occasion . ($details !== '' ? "\n\n" . $details : '');

        try {
            $booking = app(BookingService::class)->createSpecialResort([
                'check_in' => $request->check_in,
                'check_out' => $request->check_out,
                'guests_count' => $request->guests_count,
                'user_id' => $isRegistered ? $request->user_id : null,
                'guest_name_manual' => $isRegistered ? null : $walkInName,
                'guest_contact_manual' => $isRegistered ? null : $walkInContact,
                'special_requests' => $notes,
                'payment_method' => $request->payment_method,
                'booking_source' => 'manual',
                'created_by' => Auth::id(),
            ]);

            // Manual exclusive bookings are always approved on create.
            $booking = app(BookingService::class)->approveSpecial($booking, Auth::id());
        } catch (BookingConflictException | InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        AuditLog::log('exclusive_booking_created', $booking, null, [
            'created_by' => Auth::id(),
            'booking' => $booking->toArray(),
        ]);

        if ($booking->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Exclusive Stay Created',
                "An exclusive full-resort stay ({$booking->reference_no}) was created for you by the resort.",
                ['booking_id' => $booking->id, 'reference_no' => $booking->reference_no]
            );
        }

        return redirect()->route('bookings.index', ['type' => 'exclusive'])
            ->with('success', "Exclusive booking {$booking->reference_no} saved for {$booking->guest_name}.");
    }

    public function updateExclusiveBooking(Request $request, Booking $booking)
    {
        $request->validate([
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
            'extra_hours' => 'nullable|integer|min:0|max:12',
            'effective_check_out_time' => 'nullable|date_format:H:i',
            'activity_ids' => 'nullable|array',
            'activity_ids.*' => 'integer|exists:resort_activities,id',
            'activity_quantities' => 'nullable|array',
            'activity_quantities.*' => 'nullable|integer|min:1|max:50',
            'keep_custom_addon_ids' => 'nullable|array',
            'keep_custom_addon_ids.*' => 'integer',
            'custom_addon_title' => 'nullable|string|max:120',
            'custom_addon_price' => 'nullable|numeric|min:0|max:500000',
            'custom_addon_qty' => 'nullable|integer|min:1|max:50',
            'guests_count' => 'required|integer|min:1|max:' . \App\Models\CapacitySchedule::visitorCap(),
            'special_requests' => 'nullable|string|max:1000',
            'guest_name' => SignupChecks::nameRules(false, $booking->guest_name_manual, true),
            'guest_contact' => 'nullable|string|max:100',
        ]);

        try {
            $payload = [
                'check_in' => $request->check_in,
                'check_out' => $request->check_out,
                'extra_hours' => $request->input('extra_hours'),
                'effective_check_out_time' => $request->input('effective_check_out_time') ?: null,
                'guests_count' => $request->guests_count,
                'special_requests' => $request->special_requests,
                'guest_name_manual' => $request->guest_name,
                'guest_contact_manual' => $request->guest_contact,
                'modification_notes' => 'Exclusive stay updated by ' . Auth::user()->name . '.',
            ];
            if ($request->boolean('sync_activities')) {
                $payload['activity_ids'] = $request->input('activity_ids', []);
                $payload['activity_quantities'] = $request->input('activity_quantities', []);
                $payload['keep_custom_addon_ids'] = $request->input('keep_custom_addon_ids', []);
            }
            if ($request->filled('custom_addon_title') && (float) $request->input('custom_addon_price', 0) > 0) {
                $payload['custom_addon_title'] = $request->input('custom_addon_title');
                $payload['custom_addon_price'] = $request->input('custom_addon_price');
                $payload['custom_addon_qty'] = $request->input('custom_addon_qty', 1);
            }
            $booking = app(BookingService::class)->updateSpecialResort($booking, $payload);
        } catch (BookingConflictException | InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($booking->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Exclusive Stay Updated',
                "Your exclusive stay {$booking->reference_no} was updated to " . $booking->checkInDate()->format('m/d/Y') . ' – ' . $booking->checkOutDate()->format('m/d/Y') . '.',
                ['booking_id' => $booking->id]
            );
        }

        return redirect()->route('bookings.index', ['type' => 'exclusive'])
            ->with('success', "Exclusive booking {$booking->reference_no} was updated. New total is ₱" . number_format((float) $booking->total_amount, 2) . '.')
            ->with('reopen_booking_id', $booking->id);
    }

    public function updateRegularBooking(Request $request, Booking $booking)
    {
        $request->validate([
            'accommodation_unit_id' => 'nullable|integer|exists:accommodation_units,id',
            'check_in' => 'nullable|date',
            'check_out' => 'nullable|required_with:check_in|date|after:check_in',
            'booking_date' => 'nullable|date',
            'hour_start' => 'nullable|date_format:H:i',
            'hours_count' => 'nullable|integer|min:1|max:12',
            'extra_hours' => 'nullable|integer|min:0|max:12',
            'effective_check_out_time' => 'nullable|date_format:H:i',
            'activity_ids' => 'nullable|array',
            'activity_ids.*' => 'integer|exists:resort_activities,id',
            'activity_quantities' => 'nullable|array',
            'activity_quantities.*' => 'nullable|integer|min:1|max:50',
            'keep_custom_addon_ids' => 'nullable|array',
            'keep_custom_addon_ids.*' => 'integer',
            'custom_addon_title' => 'nullable|string|max:120',
            'custom_addon_price' => 'nullable|numeric|min:0|max:500000',
            'custom_addon_qty' => 'nullable|integer|min:1|max:50',
            'guests_count' => 'required_without:adults|nullable|integer|min:1|max:200',
            'adults' => 'nullable|integer|min:1|max:200',
            'children' => 'nullable|integer|min:0|max:200',
            'special_requests' => 'nullable|string|max:1000',
            'guest_name' => SignupChecks::nameRules(false, $booking->guest_name_manual, true),
            'guest_contact' => 'nullable|string|max:100',
        ], [
            'check_out.after' => 'Check-out must be after check-in.',
        ]);

        $oldTotal = (float) $booking->total_amount;
        $hadMajorChange = ((int) $request->input('accommodation_unit_id') && (int) $request->input('accommodation_unit_id') !== (int) $booking->accommodation_unit_id)
            || ($request->filled('check_in') && $request->check_in !== $booking->checkInDate()->format('Y-m-d'))
            || ($request->filled('check_out') && $request->check_out !== $booking->checkOutDate()->format('Y-m-d'))
            || ($request->filled('booking_date') && $request->booking_date !== $booking->checkInDate()->format('Y-m-d'))
            || ($request->filled('hour_start') && $request->hour_start !== $booking->hour_start)
            || ($request->filled('hours_count') && (int) $request->hours_count !== (int) ($booking->hours_count ?? 1))
            || ((int) $request->input('extra_hours', $booking->extra_hours ?? 0) !== (int) ($booking->extra_hours ?? 0))
            || ($request->filled('effective_check_out_time') && $request->effective_check_out_time !== $booking->effective_check_out_time);

        try {
            $payload = [
                'accommodation_unit_id' => $request->input('accommodation_unit_id') ?: null,
                'check_in' => $request->check_in,
                'check_out' => $request->check_out,
                'booking_date' => $request->booking_date,
                'hour_start' => $request->hour_start,
                'hours_count' => $request->input('hours_count'),
                'extra_hours' => $request->input('extra_hours'),
                'effective_check_out_time' => $request->input('effective_check_out_time') ?: null,
                'guests_count' => $request->filled('adults')
                    ? max(1, (int) $request->input('adults') + max(0, (int) $request->input('children', 0)))
                    : (int) $request->guests_count,
                'guest_name_manual' => $request->guest_name,
                'guest_contact_manual' => $request->guest_contact,
            ];
            if ($request->filled('adults')) {
                $payload['adults'] = (int) $request->input('adults');
                $payload['children'] = max(0, (int) $request->input('children', 0));
            }
            if ($request->has('special_requests')) {
                $payload['special_requests'] = $request->special_requests;
            }
            if ($request->boolean('sync_activities')) {
                $payload['activity_ids'] = $request->input('activity_ids', []);
                $payload['activity_quantities'] = $request->input('activity_quantities', []);
                $payload['keep_custom_addon_ids'] = $request->input('keep_custom_addon_ids', []);
            }
            if ($request->filled('custom_addon_title') && (float) $request->input('custom_addon_price', 0) > 0) {
                $payload['custom_addon_title'] = $request->input('custom_addon_title');
                $payload['custom_addon_price'] = $request->input('custom_addon_price');
                $payload['custom_addon_qty'] = $request->input('custom_addon_qty', 1);
            }
            $booking = app(BookingService::class)->updateRegular($booking, $payload);
        } catch (BookingConflictException | InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($booking->user_id && !$hadMajorChange) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'booking',
                'Reservation Updated',
                "Your reservation {$booking->reference_no} was updated by the resort.",
                ['booking_id' => $booking->id]
            );
        }

        $booking->loadMissing('payment');
        $paidCredit = $booking->payment ? round((float) $booking->payment->amountCollected(), 2) : 0.0;
        $newBalance = $booking->payment ? round((float) ($booking->payment->metadata['balance'] ?? 0), 2) : 0.0;
        $refundDue = ($booking->payment && $booking->payment->refundState() === 'due')
            ? round((float) ($booking->payment->metadata['refund_amount'] ?? 0), 2)
            : 0.0;

        $message = "Booking {$booking->reference_no} updated.";
        if (round((float) $booking->total_amount, 2) !== round($oldTotal, 2)) {
            $message .= ' New total: ₱' . number_format((float) $booking->total_amount, 2) . '.';
        }
        if ($paidCredit > 0) {
            $message .= ' ₱' . number_format($paidCredit, 2) . ' payment credit reused';
            if ($refundDue > 0) {
                $message .= ' — Refund due to guest: ₱' . number_format($refundDue, 2) . '.';
            } elseif ($newBalance > 0) {
                $message .= ' — Remaining balance due: ₱' . number_format($newBalance, 2) . '.';
            } else {
                $message .= ' — Paid in full (₱0.00 balance).';
            }
        }

        return back()->with('success', $message)->with('reopen_booking_id', $booking->id);
    }

    public function addBookingItems(Request $request, Booking $booking)
    {
        $request->validate([
            'accommodation_unit_ids' => 'nullable|array|max:20',
            'accommodation_unit_ids.*' => 'integer|exists:accommodation_units,id',
            'activity_ids' => 'nullable|array|max:20',
            'activity_ids.*' => 'integer|exists:resort_activities,id',
        ]);

        $unitIds = collect((array) $request->input('accommodation_unit_ids', []))->map(fn($v) => (int) $v)->filter()->unique()->values()->all();
        $actIds = collect((array) $request->input('activity_ids', []))->map(fn($v) => (int) $v)->filter()->unique()->values()->all();

        if (empty($unitIds) && empty($actIds)) {
            return back()->with('error', 'Select at least one room, cottage, or activity to add.')->with('reopen_booking_id', $booking->id);
        }

        $nights = $booking->isHourly() ? 1 : max(1, (int) ($booking->nights_count ?: 1));
        $checkIn = $booking->checkInDate()->format('Y-m-d');
        $checkOut = $booking->checkOutDate()->format('Y-m-d');
        $addedLabels = [];

        if (!empty($unitIds)) {
            $checkUnits = AccommodationUnit::query()->whereIn('id', $unitIds)->get();
            foreach ($checkUnits as $unit) {
                if (!$unit->is_available) {
                    return back()->with('error', "{$unit->unit_number} is currently unavailable ({$unit->statusLabel()}).")->with('reopen_booking_id', $booking->id);
                }
                if (!$booking->isSpecialResort() && Booking::hasOverlap($unit->id, $checkIn, $checkOut, $booking->id)) {
                    return back()->with('error', "{$unit->unit_number} is already booked on those dates.")->with('reopen_booking_id', $booking->id);
                }
            }
        }

        DB::transaction(function () use ($booking, $unitIds, $actIds, $nights, &$addedLabels) {
            if (!empty($unitIds)) {
                $units = AccommodationUnit::query()->whereIn('id', $unitIds)->get();
                foreach ($units as $unit) {
                    $periodUnit = $unit->unit_type === 'cottage' ? ($nights === 1 ? 'day' : 'days') : ($nights === 1 ? 'night' : 'nights');
                    $title = trim($unit->unit_number . ($unit->variant_label ? ' · ' . $unit->variant_label : '')) . ' (' . $nights . ' ' . $periodUnit . ')';
                    \App\Models\BookingActivity::create([
                        'booking_id' => $booking->id,
                        'resort_activity_id' => null,
                        'title' => $title,
                        'price' => round((float) $unit->price_per_night, 2),
                        'quantity' => $nights,
                    ]);
                    $addedLabels[] = $unit->unit_number;
                }
            }

            if (!empty($actIds)) {
                $acts = \App\Models\ResortActivity::query()->whereIn('id', $actIds)->get();
                foreach ($acts as $act) {
                    $existing = $booking->activities()->where('resort_activity_id', $act->id)->first();
                    if ($existing) {
                        $existing->increment('quantity');
                    } else {
                        \App\Models\BookingActivity::create([
                            'booking_id' => $booking->id,
                            'resort_activity_id' => $act->id,
                            'title' => $act->title,
                            'price' => round((float) $act->price, 2),
                            'quantity' => 1,
                        ]);
                    }
                    $addedLabels[] = $act->title;
                }
            }

            $booking->unsetRelation('activities');
            $booking->load(['accommodationUnit', 'activities', 'payment']);

            $items = [];
            if ($booking->isSpecialResort()) {
                $exRate = app(BookingService::class)->exclusiveNightlyRate();
                $items[] = [
                    'key' => 'exclusive_package',
                    'category' => 'accommodation',
                    'description' => 'Exclusive full-resort package — ' . $nights . ' ' . ($nights === 1 ? 'night' : 'nights'),
                    'quantity' => $nights,
                    'unit_price' => $exRate,
                    'tax_class' => 'standard',
                ];
            } elseif ($booking->accommodationUnit) {
                $u = $booking->accommodationUnit;
                if ($booking->isHourly()) {
                    $hrs = max(1, (int) ($booking->hours_count ?: 1));
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $u->unit_number . ' — ' . $hrs . ' ' . ($hrs === 1 ? 'hour' : 'hours'),
                        'quantity' => $hrs,
                        'unit_price' => $u->hourlyRate(),
                        'tax_class' => 'standard',
                    ];
                } else {
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $u->unit_number . ' — ' . $nights . ' ' . ($nights === 1 ? 'night' : 'nights'),
                        'quantity' => $nights,
                        'unit_price' => (float) $u->price_per_night,
                        'tax_class' => 'standard',
                    ];
                }
            }

            $extraHours = (int) ($booking->extra_hours ?? 0);
            if ($extraHours > 0 && !$booking->isHourly() && $booking->accommodationUnit) {
                $items[] = [
                    'key' => 'extra_hours',
                    'category' => 'fee',
                    'description' => 'Extended time — ' . $extraHours . ' extra ' . ($extraHours === 1 ? 'hour' : 'hours'),
                    'quantity' => $extraHours,
                    'unit_price' => $booking->accommodationUnit->hourlyRate(),
                    'tax_class' => 'standard',
                ];
            }

            foreach ($booking->activities as $actRow) {
                $items[] = [
                    'key' => 'activity_' . $actRow->id,
                    'category' => 'activity',
                    'description' => $actRow->title,
                    'quantity' => max(1, (int) $actRow->quantity),
                    'unit_price' => (float) $actRow->price,
                    'tax_class' => 'standard',
                ];
            }

            $discountParam = null;
            if ($booking->discount_id && ($dModel = \App\Models\Discount::find($booking->discount_id))) {
                $grossSub = round(array_sum(array_map(fn($i) => $i['quantity'] * $i['unit_price'], $items)), 2);
                $actSub = round(array_sum(array_map(fn($i) => ($i['category'] ?? '') === 'activity' ? $i['quantity'] * $i['unit_price'] : 0.0, $items)), 2);
                $eligibleSub = match ($dModel->applies_to) {
                    'room' => $booking->accommodationUnit?->unit_type === 'room' ? round($grossSub - $actSub, 2) : 0.0,
                    'cottage' => $booking->accommodationUnit?->unit_type === 'cottage' ? round($grossSub - $actSub, 2) : 0.0,
                    'activity' => $actSub,
                    default => $grossSub,
                };
                $amt = $dModel->computeAmount($eligibleSub);
                if ($amt > 0) {
                    $discountParam = ['id' => $dModel->id, 'label' => $dModel->name . ' (' . $dModel->formattedValue() . ')', 'amount' => $amt];
                }
            } elseif ((float) $booking->discount_amount > 0) {
                $discountParam = ['amount' => (float) $booking->discount_amount];
            }
            $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate($items, $discountParam, [
                'payment_method' => $booking->payment?->gateway ?? 'cash',
                'payment_plan' => $booking->payment?->metadata['payment_plan'] ?? 'full',
            ]);

            $booking->update(array_merge([
                'modified_at' => now(),
                'modification_notes' => 'Added ' . implode(', ', $addedLabels) . ' by ' . Auth::user()->name . '.',
            ], $breakdown->snapshotColumns()));
            app(\App\Services\Pricing\PriceBreakdownService::class)->persist($booking, $breakdown);

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $total = $breakdown->grandTotal;
                $paid = $booking->payment->amountCollected();
                $meta['stay_total'] = $total;
                $meta['balance'] = round(max(0, $total - $paid), 2);
                $paymentData = ['metadata' => $meta];
                if ($booking->payment->status === 'pending') {
                    $paymentData['amount'] = $total;
                }
                $booking->payment->update($paymentData);
            }
        });

        $fresh = $booking->fresh(['accommodationUnit', 'activities', 'payment', 'user']);
        broadcast(new \App\Events\BookingUpdated($fresh));
        app(\App\Services\SupabaseSyncService::class)->pushBooking($fresh);
        \App\Support\Realtime::bumpBookings();

        if ($fresh->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $fresh->user_id,
                'booking',
                'Booking Add-ons Added',
                'Added ' . implode(', ', $addedLabels) . " to your booking {$fresh->reference_no}. New total is ₱" . number_format((float) $fresh->total_amount, 2) . '.',
                ['booking_id' => $fresh->id]
            );
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Added ' . implode(', ', $addedLabels) . " to {$fresh->reference_no}. New total is ₱" . number_format((float) $fresh->total_amount, 2) . '.')
            ->with('reopen_booking_id', $fresh->id);
    }

    public function removeBookingItem(Request $request, Booking $booking, \App\Models\BookingActivity $bookingActivity)
    {
        if ((int) $bookingActivity->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $removedTitle = $bookingActivity->title;
        $nights = $booking->isHourly() ? 1 : max(1, (int) ($booking->nights_count ?: 1));

        DB::transaction(function () use ($booking, $bookingActivity, $removedTitle, $nights) {
            $bookingActivity->delete();

            $booking->unsetRelation('activities');
            $booking->load(['accommodationUnit', 'activities', 'payment']);

            $items = [];
            if ($booking->isSpecialResort()) {
                $exRate = app(BookingService::class)->exclusiveNightlyRate();
                $items[] = [
                    'key' => 'exclusive_package',
                    'category' => 'accommodation',
                    'description' => 'Exclusive full-resort package — ' . $nights . ' ' . ($nights === 1 ? 'night' : 'nights'),
                    'quantity' => $nights,
                    'unit_price' => $exRate,
                    'tax_class' => 'standard',
                ];
            } elseif ($booking->accommodationUnit) {
                $u = $booking->accommodationUnit;
                if ($booking->isHourly()) {
                    $hrs = max(1, (int) ($booking->hours_count ?: 1));
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $u->unit_number . ' — ' . $hrs . ' ' . ($hrs === 1 ? 'hour' : 'hours'),
                        'quantity' => $hrs,
                        'unit_price' => $u->hourlyRate(),
                        'tax_class' => 'standard',
                    ];
                } else {
                    $items[] = [
                        'key' => 'accommodation',
                        'category' => 'accommodation',
                        'description' => $u->unit_number . ' — ' . $nights . ' ' . ($nights === 1 ? 'night' : 'nights'),
                        'quantity' => $nights,
                        'unit_price' => (float) $u->price_per_night,
                        'tax_class' => 'standard',
                    ];
                }
            }

            $extraHours = (int) ($booking->extra_hours ?? 0);
            if ($extraHours > 0 && !$booking->isHourly() && $booking->accommodationUnit) {
                $items[] = [
                    'key' => 'extra_hours',
                    'category' => 'fee',
                    'description' => 'Extended time — ' . $extraHours . ' extra ' . ($extraHours === 1 ? 'hour' : 'hours'),
                    'quantity' => $extraHours,
                    'unit_price' => $booking->accommodationUnit->hourlyRate(),
                    'tax_class' => 'standard',
                ];
            }

            foreach ($booking->activities as $actRow) {
                $items[] = [
                    'key' => 'activity_' . $actRow->id,
                    'category' => 'activity',
                    'description' => $actRow->title,
                    'quantity' => max(1, (int) $actRow->quantity),
                    'unit_price' => (float) $actRow->price,
                    'tax_class' => 'standard',
                ];
            }

            $discountParam = null;
            if ($booking->discount_id && ($dModel = \App\Models\Discount::find($booking->discount_id))) {
                $grossSub = round(array_sum(array_map(fn($i) => $i['quantity'] * $i['unit_price'], $items)), 2);
                $actSub = round(array_sum(array_map(fn($i) => ($i['category'] ?? '') === 'activity' ? $i['quantity'] * $i['unit_price'] : 0.0, $items)), 2);
                $eligibleSub = match ($dModel->applies_to) {
                    'room' => $booking->accommodationUnit?->unit_type === 'room' ? round($grossSub - $actSub, 2) : 0.0,
                    'cottage' => $booking->accommodationUnit?->unit_type === 'cottage' ? round($grossSub - $actSub, 2) : 0.0,
                    'activity' => $actSub,
                    default => $grossSub,
                };
                $amt = $dModel->computeAmount($eligibleSub);
                if ($amt > 0) {
                    $discountParam = ['id' => $dModel->id, 'label' => $dModel->name . ' (' . $dModel->formattedValue() . ')', 'amount' => $amt];
                }
            } elseif ((float) $booking->discount_amount > 0) {
                $discountParam = ['amount' => (float) $booking->discount_amount];
            }
            $breakdown = app(\App\Services\Pricing\PriceBreakdownService::class)->calculate($items, $discountParam, [
                'payment_method' => $booking->payment?->gateway ?? 'cash',
                'payment_plan' => $booking->payment?->metadata['payment_plan'] ?? 'full',
            ]);

            $booking->update(array_merge([
                'modified_at' => now(),
                'modification_notes' => 'Removed ' . $removedTitle . ' by ' . Auth::user()->name . '.',
            ], $breakdown->snapshotColumns()));
            app(\App\Services\Pricing\PriceBreakdownService::class)->persist($booking, $breakdown);

            if ($booking->payment) {
                $meta = $booking->payment->metadata ?? [];
                $total = $breakdown->grandTotal;
                $paid = $booking->payment->amountCollected();
                $meta['stay_total'] = $total;
                $meta['balance'] = round(max(0, $total - $paid), 2);
                $paymentData = ['metadata' => $meta];
                if ($booking->payment->status === 'pending') {
                    $paymentData['amount'] = $total;
                }
                $booking->payment->update($paymentData);
            }
        });

        $fresh = $booking->fresh(['accommodationUnit', 'activities', 'payment', 'user']);
        broadcast(new \App\Events\BookingUpdated($fresh));
        app(\App\Services\SupabaseSyncService::class)->pushBooking($fresh);
        \App\Support\Realtime::bumpBookings();

        if ($fresh->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $fresh->user_id,
                'booking',
                'Booking Add-on Removed',
                "Removed {$removedTitle} from your booking {$fresh->reference_no}. New total is ₱" . number_format((float) $fresh->total_amount, 2) . '.',
                ['booking_id' => $fresh->id]
            );
        }

        return redirect()->route('bookings.index')
            ->with('success', "Removed {$removedTitle} from {$fresh->reference_no}. New total is ₱" . number_format((float) $fresh->total_amount, 2) . '.')
            ->with('reopen_booking_id', $fresh->id);
    }

    public function destroyBooking(Booking $booking)
    {
        if ($booking->status !== Booking::STATUS_CANCELLED) {
            return back()->with('error', 'Cancel this booking first. Only a cancelled booking can be removed.');
        }

        if ($booking->payment && $booking->payment->status === 'success') {
            return back()->with('error', 'This booking still holds a confirmed payment. Settle the refund on the Payments page before removing it.');
        }

        if ($booking->payment && in_array($booking->payment->refundState(), ['due', 'available'], true)) {
            return back()->with('error', 'The guest sent money for this booking. Record the refund on the Payments page before removing it.');
        }

        $reference = $booking->reference_no;
        AuditLog::log('booking_removed', $booking, $booking->toArray(), null);
        $booking->delete();

        return back()->with('success', "Booking {$reference} was removed from the list.");
    }

    public function bookingExtensionsIndex(Request $request)
    {
        return redirect()->route('bookings.index', array_merge(
            $request->query(),
            ['focus' => 'extensions']
        ));
    }

    public function approveBookingExtension(Request $request, BookingExtension $extension)
    {
        try {
            app(BookingExtensionService::class)->approve($extension, $request->user());
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->forgetBookingTabCaches();

        return back()->with('success', "Extension #{$extension->id} approved and applied.");
    }

    public function rejectBookingExtension(Request $request, BookingExtension $extension)
    {
        $data = $request->validate([
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        try {
            app(BookingExtensionService::class)->reject(
                $extension,
                $request->user(),
                $data['rejection_reason'] ?? null
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->forgetBookingTabCaches();

        return back()->with('success', "Extension #{$extension->id} was rejected. The original booking is unchanged.");
    }

    private function forgetBookingTabCaches(): void
    {
        Cache::forget('bookings.tab_counts');
        Cache::forget('bookings.extension_status_counts');
        Cache::forget('bookings.schedule_status_counts');
        \App\Support\Realtime::bumpBookings();
    }

    public function bookingScheduleRequestsIndex(Request $request)
    {
        return redirect()->route('bookings.index', array_merge(
            $request->query(),
            ['focus' => 'schedule']
        ));
    }

    public function approveBookingScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest)
    {
        $data = $request->validate([
            'suggested_time' => 'nullable|string|max:20',
        ]);

        try {
            app(BookingScheduleRequestService::class)->approve(
                $scheduleRequest,
                $request->user(),
                $data['suggested_time'] ?? null
            );
        } catch (InvalidBookingTransitionException | BookingConflictException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->forgetBookingTabCaches();

        return back()->with('success', "{$scheduleRequest->typeLabel()} #{$scheduleRequest->id} approved and applied.");
    }

    public function rejectBookingScheduleRequest(Request $request, BookingScheduleRequest $scheduleRequest)
    {
        $data = $request->validate([
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        try {
            app(BookingScheduleRequestService::class)->reject(
                $scheduleRequest,
                $request->user(),
                $data['rejection_reason'] ?? null
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->forgetBookingTabCaches();

        return back()->with('success', "{$scheduleRequest->typeLabel()} #{$scheduleRequest->id} was rejected. The original schedule is unchanged.");
    }

    public function bookingExpirationsIndex(Request $request)
    {
        return redirect()->route('bookings.index', array_merge(
            $request->query(),
            ['focus' => 'expirations']
        ));
    }

    public function runBookingExpirations(Request $request)
    {
        $result = app(ExpirationService::class)->processDue();

        $this->forgetBookingTabCaches();

        return back()->with('success', sprintf(
            'Expiration run finished: %d booking(s), %d extension(s), %d reminder(s), %d hold(s) swept.',
            $result['bookings'],
            $result['extensions'],
            $result['reminders'],
            $result['holds_released']
        ));
    }

    public function releaseReservationHold(Request $request, ReservationHold $hold)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        try {
            app(ExpirationService::class)->manualReleaseHold($hold, $request->user(), $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->forgetBookingTabCaches();

        return back()->with('success', "Hold #{$hold->id} released.");
    }

    // ─── Payment Logic ────────────────────────────────────────
    public function paymentsIndex(Request $request)
    {
        // Payments whose booking was deleted are left out everywhere on this page.
        $baseAll = fn() => Payment::query()->whereHas('booking');
        $base = fn() => Payment::query()->whereHas('booking')->leadOnly();

        $query = $base()->with([
            'booking.user' => fn($q) => $q->withTrashed(),
            'booking.accommodationUnit' => fn($q) => $q->withTrashed(),
        ]);
        $refundsDue = $base()->with('booking')
            ->whereIn('status', ['success', 'refunded'])
            ->whereHas('booking', fn($bq) => $bq->where('status', Booking::STATUS_CANCELLED))
            ->get()
            ->filter(fn(Payment $payment) => $payment->refundState() === 'due');

        if ($request->status === 'refund_due') {
            $query->whereKey($refundsDue->modelKeys());
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('gateway')) {
            $query->where('gateway', $request->gateway);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_id', 'like', "%{$search}%")
                    ->orWhereHas('booking', fn($bq) => $bq->where('reference_no', 'like', "%{$search}%")
                        ->orWhere('group_reference_no', 'like', "%{$search}%")
                        ->orWhereHas('accommodationUnit', fn($aq) => $aq->withTrashed()->where('unit_number', 'like', "%{$search}%"))
                        ->orWhereHas('user', fn($uq) => $uq->withTrashed()->where('name', 'like', "%{$search}%")));
            });
        }

        $payments = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15);

        $totalSuccess = round((float) $baseAll()->where('status', 'success')->sum('amount'), 2);
        $statusCounts = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $gatewayCounts = $base()->selectRaw('gateway, count(*) as total')->groupBy('gateway')->pluck('total', 'gateway');
        $paymentMethods = PaymentMethod::withGateways();

        $pending = $base()->with('booking')->where('status', 'pending')->get();
        $toReview = $pending->filter(fn(Payment $payment) => $payment->proof_path || $payment->guestReference());
        $totalPending = round((float) $toReview->sum(fn(Payment $payment) => $payment->chargeAmount()), 2);
        $pendingCount = $toReview->count();
        $awaitingReceiptCount = $pending->count() - $pendingCount;

        $refundDueCount = $refundsDue->count();
        $refundDueTotal = round($refundsDue->sum(fn(Payment $payment) => $payment->suggestedRefund()), 2);

        $refundsSent = $base()->whereNotNull('metadata')->get(['id', 'metadata'])->filter(fn(Payment $payment) => $payment->refundSent());
        $refundSentCount = $refundsSent->count();
        $refundSentTotal = round($refundsSent->sum(fn(Payment $payment) => (float) $payment->refundSent()['amount']), 2);

        return view('payments.index', compact(
            'payments',
            'totalSuccess',
            'totalPending',
            'pendingCount',
            'awaitingReceiptCount',
            'statusCounts',
            'gatewayCounts',
            'paymentMethods',
            'refundDueCount',
            'refundDueTotal',
            'refundSentCount',
            'refundSentTotal'
        ));
    }

    public function paymentShow(Payment $payment)
    {
        if (($lead = $payment->leadPayment()) && $lead->id !== $payment->id) {
            return redirect()->route('payments.show', $lead);
        }
        $payment = app(\App\Services\XenditService::class)->syncQuietly($payment);
        $payment->load(['booking.user', 'booking.accommodationUnit', 'booking.activities', 'booking.discountClaims']);
        return view('payments.show', compact('payment') + ($payment->booking?->financialSummary() ?? []));
    }

    public function approvePayment(Payment $payment)
    {
        if ($payment->isCashStyle()) {
            return back()->with('error', 'Cash on Arrival must be recorded with “Record cash payment” after the money is received.');
        }

        try {
            $payment = app(BookingService::class)->approvePayment($payment);
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($payment->booking?->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $payment->booking->user_id,
                'payment',
                'Payment Confirmed',
                'Your payment of ₱' . number_format($payment->chargeAmount(), 2) . ' for booking ' . $payment->booking->displayReference() . ' has been confirmed.',
                ['booking_id' => $payment->booking_id]
            );
        }

        broadcast(new \App\Events\PaymentReceived($payment->fresh('booking')));

        return back()->with('success', 'Payment approved successfully.');
    }

    public function collectCash(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'cash_amount' => 'required|numeric|min:0.01',
            'cash_reference' => 'nullable|string|max:100',
            'cash_remarks' => 'nullable|string|max:500',
            'cash_received_confirm' => 'accepted',
        ], [
            'cash_amount.required' => 'Enter how much cash was received.',
            'cash_amount.min' => 'The amount must be more than ₱0.',
            'cash_received_confirm.accepted' => 'Confirm that the cash was physically received before saving.',
        ]);

        try {
            $payment = app(BookingService::class)->collectCashPayment(
                $payment->loadMissing('booking'),
                (float) $data['cash_amount'],
                $data['cash_reference'] ?? null,
                $data['cash_remarks'] ?? null,
                $request->user(),
                true
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->withErrors(['cash_amount' => $e->getMessage()])->withInput();
        }

        $collected = $payment->amountCollected();
        $stayTotal = round((float) (($payment->metadata['stay_total'] ?? null) ?: ($payment->booking->total_amount ?? $collected)), 2);
        $left = max(0, round($stayTotal - $collected, 2));

        broadcast(new \App\Events\PaymentReceived($payment->fresh('booking')));

        return back()->with('success', '₱' . number_format((float) $data['cash_amount'], 2) . ' cash recorded for ' . ($payment->booking->reference_no ?? 'this booking') . '.'
            . ($left > 0 ? ' ₱' . number_format($left, 2) . ' remaining balance.' : ' Payment is fully paid.'));
    }

    public function rejectPayment(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'ask_again' => 'nullable|boolean',
            'reason_code' => ['nullable', 'string', 'in:' . implode(',', array_keys(Booking::REJECTION_REASONS))],
            'reason' => 'nullable|string|max:300',
        ]);
        $reasonCode = trim((string) ($data['reason_code'] ?? ''));
        $customNote = trim((string) ($data['reason'] ?? ''));
        $reasonLabel = $reasonCode !== '' ? (Booking::REJECTION_REASONS[$reasonCode] ?? '') : '';
        $reason = trim($reasonLabel . ($reasonLabel !== '' && $customNote !== '' ? ' — ' : '') . $customNote);

        $payment = app(BookingService::class)->rejectPayment($payment, $request->boolean('ask_again'), $reason);
        $booking = $payment->booking;
        if ($booking && ($reasonCode !== '' || $customNote !== '')) {
            $booking->update([
                'rejection_reason_code' => $reasonCode ?: null,
                'rejection_reason_notes' => $customNote ?: null,
            ]);
        }
        $cancelled = $booking?->status === Booking::STATUS_CANCELLED;
        $askedAgain = ($payment->metadata['proof_status'] ?? '') === 'rejected' && !$cancelled;

        if ($booking?->user_id) {
            \App\Models\NotificationModel::notifyUser(
                $booking->user_id,
                'payment',
                match (true) {
                    $cancelled => 'Booking rejected / payment declined',
                    $askedAgain => 'Please send your payment proof again',
                    default => 'Payment Proof Verification Issue',
                },
                match (true) {
                    $cancelled => "Your booking {$booking->reference_no} was declined."
                        . ($reason !== '' ? " Reason: {$reason}." : '')
                        . ' If you already sent money, the resort will contact you about a refund.',
                    $askedAgain => "We could not verify the payment for booking {$booking->reference_no}."
                        . ($reason !== '' ? " Reason: {$reason}." : '')
                        . ' Open My Bookings and send the correct reference number and receipt again.',
                    default => "Your payment proof for booking {$booking->reference_no} could not be verified. Please re-upload a clear receipt or contact the front desk.",
                },
                ['booking_id' => $payment->booking_id, 'payment_id' => $payment->id]
            );
        }

        return back()->with('success', match (true) {
            $cancelled => "Payment declined. Booking {$booking->reference_no} was cancelled and its room or cottage is free again.",
            $askedAgain => "Payment proof sent back. The guest was asked to send the correct reference number and receipt for {$booking->reference_no}.",
            default => 'Payment declined.',
        });
    }

    public function refundPayment(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'refund_amount' => 'required|numeric|min:0.01',
            'refund_reference' => 'nullable|string|max:100',
            'refund_note' => 'nullable|string|max:500',
            'refund_proof' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'refund_amount.required' => 'Enter how much you refunded.',
            'refund_amount.min' => 'The refund must be more than ₱0.',
            'refund_proof.image' => 'Refund receipt must be a valid image (JPG, PNG, or WEBP).',
        ]);

        $eligibility = app(\App\Services\RefundEligibilityService::class)->evaluate(
            $payment,
            (float) $data['refund_amount'],
            $request->user()
        );
        if (!$eligibility['eligible']) {
            return back()->with('error', $eligibility['reason'])->withErrors(['refund_amount' => $eligibility['reason']])->withInput();
        }

        $proofPath = null;
        if ($request->hasFile('refund_proof')) {
            $proofPath = $request->file('refund_proof')->store('refund-receipts', 'public');
        }

        try {
            $payment = app(BookingService::class)->refundPayment(
                $payment,
                (float) $data['refund_amount'],
                $data['refund_reference'] ?? null,
                $data['refund_note'] ?? null,
                $request->user(),
                $proofPath
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->with('error', $e->getMessage())->withErrors(['refund_amount' => $e->getMessage()])->withInput();
        }

        $sent = $payment->refundSent();

        return back()->with('success', 'Refund of ₱' . number_format($sent['amount'], 2) . ' recorded for ' . ($payment->booking->reference_no ?? 'this payment') . '.');
    }

    public function collectBalance(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'balance_amount' => 'required|numeric|min:0.01',
            'balance_method' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(PaymentMethod::labels()))],
            'balance_reference' => 'nullable|string|max:100',
        ], [
            'balance_amount.required' => 'Enter how much the guest paid.',
            'balance_amount.min' => 'The amount must be more than ₱0.',
            'balance_method.in' => 'Choose how the guest paid.',
        ]);

        try {
            $payment = app(BookingService::class)->collectBalance(
                $payment->loadMissing('booking'),
                (float) $data['balance_amount'],
                $data['balance_method'],
                $data['balance_reference'] ?? null,
                $request->user()
            );
        } catch (InvalidBookingTransitionException $e) {
            return back()->withErrors(['balance_amount' => $e->getMessage()])->withInput();
        }

        $left = $payment->booking->balanceDue();

        return back()->with('success', '₱' . number_format((float) $data['balance_amount'], 2) . ' recorded for ' . $payment->booking->reference_no . '.'
            . ($left > 0 ? ' ₱' . number_format($left, 2) . ' is still owed.' : ' The stay is now fully paid.'));
    }



    // ─── AI Chatbot Operations & Knowledge Base ───────────────
    public function chatbotIndex()
    {
        $user = auth()->user();
        $canManageBot = $user->isAdmin() || $user->hasPermission('chatbot', 'manage');
        $tab = in_array(request('tab'), ['replies', 'assistant', 'knowledge', 'history'], true) ? request('tab') : 'chats';
        if ($tab === 'knowledge') {
            $tab = 'assistant';
        }
        if ($tab === 'history' && !$user->isAdmin()) {
            $tab = 'chats';
        }
        if ($tab === 'assistant' && !$user->isAdmin() && !$canManageBot) {
            $tab = 'chats';
        }

        $historyGroup = in_array(request('group'), ['clients', 'staff'], true) ? request('group') : 'clients';
        $clientCount = 0;
        $staffCount = 0;
        $conversations = ChatbotConversation::query()->whereRaw('0 = 1')->paginate(15);
        $logs = $conversations; // blade/compat alias while UI migrates to conversation list
        if ($tab === 'history' && $user->isAdmin()) {
            $clientCount = ChatbotConversation::fromClients()->count();
            $staffCount = ChatbotConversation::fromStaff()->count();
            $conversations = ($historyGroup === 'staff'
            ? ChatbotConversation::fromStaff()
            : ChatbotConversation::fromClients()
            )->with('user')
                ->withCount('messages')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString();
            $logs = $conversations;
        } elseif ($tab === 'chats') {
            // Own conversations for the signed-in tester (admin/staff).
            $conversations = ChatbotConversation::query()
                ->where('user_id', $user->id)
                ->with('user')
                ->withCount('messages')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->paginate(15);
            $logs = $conversations;
        }

        $totalInteractions = ChatbotConversation::count();
        $historyTotal = ChatbotConversation::fromClients()->count() + ChatbotConversation::fromStaff()->count();
        $todayInteractions = ChatbotMessage::whereDate('created_at', today())->where('sender', 'user')->count();
        $geminiConfigured = app(\App\Services\GeminiAIService::class)->isConfigured();
        $geminiModel = config('services.gemini.model', 'gemini-3.6-flash');

        $persona = SystemSetting::get('chatbot_persona', 'You are the friendly, welcoming, and knowledgeable AI resort concierge for Talisay Beach Resort in Baybay City, Leyte, Philippines.');
        $customRules = SystemSetting::get('chatbot_custom_rules', "Check-in time is 2:00 PM, Check-out is 12:00 PM. Day tour hours are from 7:00 AM to 5:00 PM. Oceanview restaurant operates from 6:00 AM to 10:00 PM. Swimming pool is open daily from 7:00 AM to 9:00 PM. Free parking available. Pets allowed in designated open cottage areas with leash.");
        $announcement = SystemSetting::get('chatbot_announcement', 'Welcome to Talisay Beach Resort! Online reservations and interactive 360 Virtual Tour are now available on our website.');
        $quickChips = SystemSetting::get('chatbot_chips', 'Room Rates, Cottage Rates, Day Tour Slots, Check-in Times, Amenities, How to Book, Directions');

        $minRoom = AccommodationUnit::rooms()->min('price_per_night') ?? 1500;
        $maxRoom = AccommodationUnit::rooms()->max('price_per_night') ?? 3200;
        $minCottage = AccommodationUnit::cottages()->min('price_per_night') ?? 2000;
        $maxCottage = AccommodationUnit::cottages()->max('price_per_night') ?? 4500;
        $availableUnits = AccommodationUnit::available()->count();
        $totalUnits = AccommodationUnit::count();

        $today = now()->format('Y-m-d');
        $cap = CapacitySchedule::getCapacityForDate($today);
        $maxCap = CapacitySchedule::visitorCap();
        $currCap = $cap ? $cap->current_count : 0;
        $remainingSlots = max(0, $maxCap - $currCap);

        $replyCount = ChatbotIntent::count();
        $replies = $tab === 'replies' ? ChatbotIntent::orderBy('category')->orderBy('keyword')->get() : collect();
        $chatbotConfig = $tab === 'assistant' ? ChatbotConfig::current() : null;
        $aiProviders = ($tab === 'assistant' && $user->isAdmin()) ? app(ChatbotAIService::class)->getProviders() : [];

        return view('chatbot.index', compact(
            'tab',
            'historyGroup',
            'clientCount',
            'staffCount',
            'canManageBot',
            'replyCount',
            'replies',
            'chatbotConfig',
            'aiProviders',
            'logs',
            'conversations',
            'totalInteractions',
            'historyTotal',
            'todayInteractions',
            'geminiConfigured',
            'geminiModel',
            'persona',
            'customRules',
            'announcement',
            'quickChips',
            'minRoom',
            'maxRoom',
            'minCottage',
            'maxCottage',
            'availableUnits',
            'totalUnits',
            'maxCap',
            'currCap',
            'remainingSlots'
        ));
    }

    public function chatbotUpdateSettings(Request $request)
    {
        $request->validate([
            'chatbot_persona' => 'nullable|string|max:1000',
            'chatbot_custom_rules' => 'nullable|string|max:3000',
            'chatbot_announcement' => 'nullable|string|max:1000',
            'chatbot_chips' => 'nullable|string|max:500',
        ]);

        SystemSetting::set('chatbot_persona', trim($request->input('chatbot_persona', '')));
        SystemSetting::set('chatbot_custom_rules', trim($request->input('chatbot_custom_rules', '')));
        SystemSetting::set('chatbot_announcement', trim($request->input('chatbot_announcement', '')));
        SystemSetting::set('chatbot_chips', trim($request->input('chatbot_chips', '')));

        return redirect()->route('chatbot.index', ['tab' => 'assistant'])
            ->with('success', 'AI Chatbot knowledge base and instructions updated successfully.');
    }

    public function chatbotClearLogs()
    {
        ChatbotMessage::query()->delete();
        ChatbotConversation::query()->delete();
        if (\Illuminate\Support\Facades\Schema::hasTable('chatbot_logs')) {
            ChatbotLog::query()->delete();
        }
        $tab = auth()->user()?->isAdmin() && request('tab') === 'history' ? 'history' : null;

        return redirect()->route('chatbot.index', array_filter(['tab' => $tab]))
            ->with('success', 'Chatbot conversations cleared successfully.');
    }

    public function chatbotDeleteLog(ChatbotLog $log)
    {
        $log->delete();
        $params = [];
        if (auth()->user()?->isAdmin() && request('tab') === 'history') {
            $params['tab'] = 'history';
            if (in_array(request('group'), ['clients', 'staff'], true)) {
                $params['group'] = request('group');
            }
        }

        return redirect()->route('chatbot.index', $params)->with('success', 'That chat was deleted.');
    }

    public function chatbotDestroyConversation(ChatbotConversation $conversation)
    {
        $conversation->delete();
        $params = [];
        if (auth()->user()?->isAdmin() && request('tab') === 'history') {
            $params['tab'] = 'history';
            if (in_array(request('group'), ['clients', 'staff'], true)) {
                $params['group'] = request('group');
            }
        }

        return redirect()->route('chatbot.index', $params)->with('success', 'That conversation was deleted.');
    }

    public function chatbotStore(Request $request)
    {
        $request->validate([
            'keyword' => 'required|string|max:255',
            'category' => 'required|in:' . implode(',', ChatbotIntent::CATEGORIES),
            'response' => 'required|string|max:2000',
            'is_active' => 'nullable|boolean',
        ]);

        $intent = ChatbotIntent::create([
            'keyword' => $request->keyword,
            'category' => $request->category,
            'response' => $request->response,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log('chatbot_intent_created', $intent, null, $intent->toArray());

        return redirect()->route('chatbot.index', ['tab' => 'replies'])->with('success', 'Chat reply added.');
    }

    public function chatbotUpdate(Request $request, ChatbotIntent $intent)
    {
        $request->validate([
            'keyword' => 'required|string|max:255',
            'category' => 'required|in:' . implode(',', ChatbotIntent::CATEGORIES),
            'response' => 'required|string|max:2000',
            'is_active' => 'boolean',
        ]);

        $oldValues = $intent->toArray();
        $intent->update([
            'keyword' => $request->keyword,
            'category' => $request->category,
            'response' => $request->response,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log('chatbot_intent_updated', $intent, $oldValues, $intent->toArray());

        return redirect()->route('chatbot.index', ['tab' => 'replies'])->with('success', 'Chat reply updated.');
    }

    public function chatbotDestroy(ChatbotIntent $intent)
    {
        $oldValues = $intent->toArray();
        $intent->delete();
        AuditLog::log('chatbot_intent_deleted', null, $oldValues, null);

        return redirect()->route('chatbot.index', ['tab' => 'replies'])->with('success', 'Chat reply removed.');
    }

    // ─── Tour Logic ───────────────────────────────────────────
    public function tourIndex()
    {
        $assets = TourAsset::orderBy('sort_order')->orderBy('id')->paginate(20);
        $all = TourAsset::all();
        $tourStats = [
            'total' => $all->count(),
            'shown' => $all->where('is_active', true)->count(),
            'hidden' => $all->where('is_active', false)->count(),
            'photos' => $all->where('type', 'image')->count(),
            'flat' => $all->where('type', 'image')->reject->isPanorama()->count(),
            'videos' => $all->where('type', 'video')->count(),
        ];

        return view('tour.index', compact('assets', 'tourStats'));
    }

    public function tourViewer()
    {
        $assets = TourAsset::active()->get();

        return view('tour.viewer', [
            'assets' => $assets,
            'navActive' => 'tour',
            'navSolid' => false,
            'resortInfo' => $this->clientResortInfo(),
        ]);
    }

    public function tourStore(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'panorama' => 'required|file|mimes:jpg,jpeg,png,webp,mp4,webm,ogv|max:51200',
            'type' => 'required|in:image,video',
            'sort_order' => 'required|integer',
        ]);

        $this->assertTourFileMatchesType($request->file('panorama'), $request->type);

        if ($request->hasFile('panorama')) {
            $path = $request->file('panorama')->store('tour-assets', 'public');

            $asset = TourAsset::create([
                'title' => $request->title,
                'description' => $request->description,
                'panorama_path' => $path,
                'type' => $request->type,
                'hotspots' => [],
                'sort_order' => $request->sort_order,
                'is_active' => true,
            ]);

            AuditLog::log('tour_asset_uploaded', $asset, null, $asset->toArray());

            return back()->with('success', 'Tour asset uploaded successfully.');
        }

        return back()->with('error', 'Failed to upload panorama file.');
    }

    public function tourUpdate(Request $request, TourAsset $asset)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'panorama' => 'nullable|file|mimes:jpg,jpeg,png,webp,mp4,webm,ogv|max:51200',
            'type' => 'required|in:image,video',
            'sort_order' => 'required|integer',
            'is_active' => 'nullable',
        ]);

        $this->assertTourFileMatchesType($request->file('panorama'), $request->type);

        $oldValues = $asset->toArray();

        $data = [
            'title' => $request->title,
            'description' => $request->description,
            'type' => $request->type,
            'sort_order' => $request->sort_order,
            'is_active' => $request->has('is_active') ? (bool) $request->is_active : false,
        ];

        if ($request->hasFile('panorama')) {
            if ($asset->panorama_path && Storage::disk('public')->exists($asset->panorama_path)) {
                Storage::disk('public')->delete($asset->panorama_path);
            }
            $data['panorama_path'] = $request->file('panorama')->store('tour-assets', 'public');
        }

        $asset->update($data);

        AuditLog::log('tour_asset_updated', $asset, $oldValues, $asset->toArray());

        return back()->with('success', 'Tour scene asset updated successfully.');
    }

    public function tourDestroy(TourAsset $asset)
    {
        $oldValues = $asset->toArray();

        if ($asset->panorama_path) {
            Storage::disk('public')->delete($asset->panorama_path);
        }

        $asset->delete();
        AuditLog::log('tour_asset_deleted', null, $oldValues, null);

        return back()->with('success', 'Tour asset deleted successfully.');
    }

    protected function assertTourFileMatchesType($file, string $type): void
    {
        if (!$file) {
            return;
        }

        $mime = (string) $file->getMimeType();
        $isImage = str_starts_with($mime, 'image/');
        $isVideo = str_starts_with($mime, 'video/');

        if ($type === 'image' && !$isImage) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'panorama' => 'Please upload an image file (JPG, PNG, or WebP) for image scenes.',
            ]);
        }

        if ($type === 'video' && !$isVideo) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'panorama' => 'Please upload a video file (MP4, WebM, or OGV) for video scenes.',
            ]);
        }
    }

    // ─── Review Logic ─────────────────────────────────────────
    public function reviewsIndex(Request $request)
    {
        Review::sweepOpenComments();

        $query = Review::with(['user', 'booking.accommodationUnit']);

        if ($request->filled('comment_status')) {
            if ($request->comment_status === 'blocked') {
                $query->where('is_comment_blocked', true);
            } elseif ($request->comment_status === 'active') {
                $query->where('is_comment_blocked', false);
            }
        } elseif ($request->filled('status')) {
            // Legacy filter support
            if ($request->status === 'blocked') {
                $query->where('is_comment_blocked', true);
            }
        }

        if ($request->rating === 'low') {
            $query->where('rating', '<=', 2);
        } elseif ($request->filled('rating')) {
            $query->where('rating', (int) $request->rating);
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('comment', 'like', $term)
                    ->orWhereHas('user', fn($u) => $u->where('name', 'like', $term))
                    ->orWhereHas('booking', fn ($b) => $b->where('reference_no', 'like', $term)->orWhere('guest_name_manual', 'like', $term));
            });
        }

        $totalReviews = Review::count();
        $activeCommentsCount = Review::where('is_comment_blocked', false)->count();
        $blockedCommentsCount = Review::where('is_comment_blocked', true)->count();
        $averageRating = Review::avg('rating') ? round(Review::avg('rating'), 1) : 0.0;
        $ratingCounts = Review::selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $lowRatingCount = Review::where('rating', '<=', 2)->count();
        $thisMonthCount = Review::where('created_at', '>=', now()->startOfMonth())->count();

        $reviews = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        return view('reviews.index', compact(
            'reviews',
            'totalReviews',
            'activeCommentsCount',
            'blockedCommentsCount',
            'averageRating',
            'ratingCounts',
            'lowRatingCount',
            'thisMonthCount'
        ));
    }

    public function blockCommentReview(Request $request, Review $review)
    {
        $request->validate(['reason' => 'nullable|string|max:255']);
        $reason = $request->filled('reason')
            ? trim($request->input('reason'))
            : 'Inappropriate language / bad words';

        $review->update([
            'is_comment_blocked' => true,
            'block_reason' => $reason,
            'comment_blocked_at' => now(),
        ]);

        AuditLog::log('review_comment_blocked', $review, ['is_comment_blocked' => false], [
            'is_comment_blocked' => true,
            'reason' => $reason,
        ]);
        app(\App\Services\SupabaseSyncService::class)->pushReview($review);

        $refNo = $review->booking->reference_no ?? 'Stay';
        \App\Models\NotificationModel::notifyUser(
            $review->user_id,
            'review',
            'Review Comment Hidden',
            "Your comment for stay {$refNo} was hidden by management for content policy violation ({$reason}). Note: Your {$review->rating}-star rating remains preserved and recorded.",
            ['review_id' => $review->id]
        );

        return back()->with('success', "Comment has been blocked for bad words. Note: Guest's {$review->rating}-star rating remains permanently preserved.");
    }

    public function unblockCommentReview(Review $review)
    {
        $review->update([
            'is_comment_blocked' => false,
            'block_reason' => 'Shown again by staff',
            'comment_blocked_at' => null,
        ]);

        AuditLog::log('review_comment_unblocked', $review, ['is_comment_blocked' => true], [
            'is_comment_blocked' => false,
        ]);
        app(\App\Services\SupabaseSyncService::class)->pushReview($review);

        $refNo = $review->booking->reference_no ?? 'Stay';
        \App\Models\NotificationModel::notifyUser(
            $review->user_id,
            'review',
            'Review Comment Restored',
            "Your comment for stay {$refNo} has been restored and is now publicly visible.",
            ['review_id' => $review->id]
        );

        return back()->with('success', 'Comment has been unblocked and restored.');
    }

    public function approveReview(Review $review)
    {
        // Reviews are now auto-approved; keeping method for backward compatibility
        $review->update(['is_approved' => true]);
        AuditLog::log('review_approved', $review);

        return back()->with('success', 'Review is active.');
    }

    public function rejectReview(Review $review)
    {
        // If rejected, block the comment while strictly preserving the star rating
        $review->update([
            'is_comment_blocked' => true,
            'block_reason' => 'Comment hidden by moderator (bad words / policy violation)',
            'comment_blocked_at' => now(),
        ]);
        AuditLog::log('review_comment_blocked', $review);
        return back()->with('success', "Comment has been blocked. Star rating of {$review->rating} stars remains preserved.");
    }

    // ─── Report Logic ─────────────────────────────────────────
    public function reportsIndex(Request $request)
    {
        $window = $this->reportDateWindow($request);
        extract($window, EXTR_SKIP);

        $receipts = $this->reportReceipts($from, $to, $dateType);
        $totalRevenue = round($receipts->sum(fn($row) => $row[1]), 2);
        $monthlyRevenue = $this->reportRevenueSeries($receipts, $group, $from, $to);
        $revenueHasData = (float) collect($monthlyRevenue)->sum('total') > 0;

        $stayStatuses = ['paid', 'checked_in', 'checked_out', 'completed'];
        $popularFilter = function ($q) use ($stayStatuses, $from, $to, $dateType) {
            $q->whereIn('status', $stayStatuses);
            $this->applyReportBookingDates($q, $from, $to, $dateType === 'payment' ? 'booking' : $dateType);
        };
        $popularBase = fn(string $type) => AccommodationUnit::query()
            ->where('unit_type', $type)
            ->withCount(['bookings' => $popularFilter])
            ->get()
            ->sort(fn($a, $b) => strnatcasecmp($a->unit_number, $b->unit_number))
            ->values()
            ->map(fn($unit) => [
                'label' => $unit->unit_number,
                'variant' => \App\Models\UnitVariant::labelFor($unit->variant),
                'url' => route($type === 'cottage' ? 'accommodations.cottages' : 'accommodations.index', ['unit' => $unit->id], false),
                'total' => (int) $unit->bookings_count,
            ]);

        $popularRooms = $popularBase('room');
        $popularCottages = $popularBase('cottage');

        $ratingDist = Review::query()
            ->when($from && $to, fn($q) => $q->whereBetween('created_at', [$from, $to]))
            ->selectRaw('rating, COUNT(*) as count')
            ->groupBy('rating')
            ->pluck('count', 'rating');

        $pendingQuery = Payment::query()->where('status', 'pending');
        $failedQuery = Payment::query()->where('status', 'failed');
        $this->applyReportPaymentDates($pendingQuery, $from, $to, $dateType);
        $this->applyReportPaymentDates($failedQuery, $from, $to, $dateType);

        $bookingQuery = Booking::query()->with(['user', 'accommodationUnit', 'payment']);
        $this->applyReportBookingDates($bookingQuery, $from, $to, $dateType === 'payment' ? 'booking' : $dateType);

        $pendingAmount = (clone $pendingQuery)->sum('amount');
        $failedAmount = (clone $failedQuery)->sum('amount');
        $refundedAmount = $this->reportRefundedTotal($from, $to, $dateType);
        $totalBookings = (clone $bookingQuery)->count();
        $avgRating = round(
            Review::query()
                ->where('is_approved', true)
                ->when($from && $to, fn($q) => $q->whereBetween('created_at', [$from, $to]))
                ->avg('rating') ?? 0,
            1
        );

        $salesPayments = Payment::query()
            ->whereKey($receipts->pluck(2)->unique()->all())
            ->with(['booking.user', 'booking.accommodationUnit'])
            ->orderByDesc(DB::raw('coalesce(paid_at, created_at)'))
            ->limit(100)
            ->get();

        $paymentDetails = Payment::query()
            ->with(['booking.user', 'booking.accommodationUnit'])
            ->whereIn('status', ['pending', 'failed', 'refunded', 'success']);
        $this->applyReportPaymentDates($paymentDetails, $from, $to, $dateType);
        $paymentDetails = $paymentDetails->latest()->limit(120)->get();

        $reservationRows = (clone $bookingQuery)->latest()->limit(100)->get();

        $activeReportStays = (clone $bookingQuery)
            ->whereIn('status', $stayStatuses)
            ->get();
        $vatTotal = round((float) $activeReportStays->sum('tax_amount'), 2);
        $approvedDiscountsTotal = round((float) $activeReportStays->sum('discount_amount'), 2);
        $receivablesTotal = round((float) $activeReportStays
            ->filter(fn (Booking $b) => $b->isGroupLead())
            ->sum(fn (Booking $b) => max(0.0, $b->groupBalanceDue())), 2);

        $cancelledBookings = (clone $bookingQuery)->where('status', Booking::STATUS_CANCELLED)->get();
        $cancelledAmount = (float) $cancelledBookings->sum('total_amount');
        $cancelledCount = $cancelledBookings->count();
        $lossAmount = round((float) $refundedAmount, 2);
        $stayStats = $this->reportStayStats((clone $bookingQuery)->get(), $cancelledCount);

        $bookingStatusCounts = (clone $bookingQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $paymentStatusCounts = Payment::query();
        $this->applyReportPaymentDates($paymentStatusCounts, $from, $to, $dateType);
        $paymentStatusCounts = $paymentStatusCounts
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        // ── Phase 4: Guest Reports (High Priority — aligned 1:1 with Check-In & Out Monitoring) ──
        $currentlyStayingBookings = Booking::with(['user', 'accommodationUnit', 'guests'])
            ->leadOnly()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->orderBy('check_out_date')
            ->orderBy('id')
            ->get();
        $currentlyStayingGuestCount = 0;
        foreach ($currentlyStayingBookings as $csLead) {
            $bookedCnt = (int) $csLead->groupGuestsCount();
            if (\App\Models\BookingGuest::ready()) {
                $sibIds = $csLead->groupSiblings()->pluck('id')->all();
                $manifestGuests = \App\Models\BookingGuest::whereIn('booking_id', $sibIds)->get(['id', 'checked_in_at']);
                if ($manifestGuests->isNotEmpty()) {
                    $arrivedCnt = $manifestGuests->whereNotNull('checked_in_at')->count();
                    if ($arrivedCnt > 0) {
                        $currentlyStayingGuestCount += $arrivedCnt;
                        continue;
                    }
                }
            }
            $currentlyStayingGuestCount += $bookedCnt;
        }

        $monthStart = now('Asia/Manila')->startOfMonth()->toDateString();
        $monthEnd = now('Asia/Manila')->endOfMonth()->toDateString();
        $monthBookings = Booking::with('accommodationUnit')
            ->whereIn('status', ['paid', 'checked_in', 'checked_out', 'completed'])
            ->whereDate('check_in_date', '>=', $monthStart)
            ->whereDate('check_in_date', '<=', $monthEnd)
            ->get();
        $currentMonthTotalGuests = (int) $monthBookings->sum('guests_count');
        $currentMonthBookingCount = $monthBookings->count();
        $currentMonthRoomGuests = (int) $monthBookings->filter(fn($b) => ($b->accommodationUnit?->unit_type ?? 'room') === 'room')->sum('guests_count');
        $currentMonthCottageGuests = (int) $monthBookings->filter(fn($b) => $b->accommodationUnit?->unit_type === 'cottage')->sum('guests_count');

        $allValidGuestBookings = Booking::with(['user', 'accommodationUnit'])
            ->whereIn('status', ['paid', 'checked_in', 'checked_out', 'completed'])
            ->orderByDesc('check_in_date')
            ->get();
        $returningGuests = $allValidGuestBookings
            ->groupBy(function (Booking $b) {
                if ($b->user_id) {
                    return 'u:' . $b->user_id;
                }
                return 'g:' . mb_strtolower(trim((string) ($b->guest_contact ?: $b->guest_name)));
            })
            ->filter(fn($grp) => $grp->count() >= 2)
            ->map(function ($grp) {
                /** @var Booking $latest */
                $latest = $grp->first();
                return [
                    'name' => (string) ($latest->guest_name ?: ($latest->user?->name ?? 'Guest')),
                    'contact' => (string) ($latest->guest_contact ?: ($latest->user?->email ?? '—')),
                    'bookings_count' => $grp->count(),
                    'rooms_count' => $grp->filter(fn($b) => ($b->accommodationUnit?->unit_type ?? '') === 'room')->count(),
                    'cottages_count' => $grp->filter(fn($b) => ($b->accommodationUnit?->unit_type ?? '') === 'cottage')->count(),
                    'total_guests' => (int) $grp->sum('guests_count'),
                    'total_spent' => round((float) $grp->sum('total_amount'), 2),
                    'last_stay' => ph_date($latest->checkInDate(), 'm/d/Y'),
                ];
            })
            ->sortByDesc('bookings_count')
            ->take(15)
            ->values();

        // ── Phase 4: Daily, Weekly & Monthly Sales + Peak Sales Highlighting ──
        $salesRangeReceipts = $this->reportReceipts(now('Asia/Manila')->subMonths(11)->startOfMonth(), now('Asia/Manila')->endOfDay(), 'payment');

        $dailySales = collect(range(13, 0))->map(function (int $ago) use ($salesRangeReceipts) {
            $day = now('Asia/Manila')->subDays($ago);
            $key = $day->toDateString();
            $matched = $salesRangeReceipts->filter(fn($r) => $r[0]->toDateString() === $key);
            return [
                'key' => $key,
                'label' => $day->format('m/d/Y'),
                'short' => $day->format('m/d'),
                'total' => round((float) $matched->sum(fn($r) => $r[1]), 2),
                'count' => $matched->count(),
            ];
        })->values();

        $weeklySales = collect(range(7, 0))->map(function (int $ago) use ($salesRangeReceipts) {
            $wStart = now('Asia/Manila')->startOfWeek()->subWeeks($ago);
            $wEnd = $wStart->copy()->endOfWeek();
            $matched = $salesRangeReceipts->filter(fn($r) => $r[0]->betweenIncluded($wStart, $wEnd));
            return [
                'key' => $wStart->toDateString(),
                'label' => $wStart->format('m/d/Y') . ' – ' . $wEnd->format('m/d/Y'),
                'short' => $wStart->format('m/d') . '–' . $wEnd->format('m/d'),
                'total' => round((float) $matched->sum(fn($r) => $r[1]), 2),
                'count' => $matched->count(),
            ];
        })->values();

        $monthlySales = collect(range(5, 0))->map(function (int $ago) use ($salesRangeReceipts) {
            $mStart = now('Asia/Manila')->startOfMonth()->subMonthsNoOverflow($ago);
            $mEnd = $mStart->copy()->endOfMonth();
            $matched = $salesRangeReceipts->filter(fn($r) => $r[0]->betweenIncluded($mStart, $mEnd));
            return [
                'key' => $mStart->format('Y-m'),
                'label' => $mStart->format('m/Y'),
                'short' => $mStart->format('m/Y'),
                'total' => round((float) $matched->sum(fn($r) => $r[1]), 2),
                'count' => $matched->count(),
            ];
        })->values();

        $peakOf = function ($series) {
            $best = collect($series)->sortByDesc('total')->first();
            return ($best && (float) $best['total'] > 0) ? $best : null;
        };
        $peakSales = [
            'daily' => $peakOf($dailySales),
            'weekly' => $peakOf($weeklySales),
            'monthly' => $peakOf($monthlySales),
        ];

        $salesBreakdownData = [
            'daily' => $dailySales->all(),
            'weekly' => $weeklySales->all(),
            'monthly' => $monthlySales->all(),
            'peaks' => $peakSales,
        ];

        return view('reports.index', compact(
            'monthlyRevenue',
            'popularRooms',
            'popularCottages',
            'ratingDist',
            'totalRevenue',
            'pendingAmount',
            'failedAmount',
            'refundedAmount',
            'vatTotal',
            'approvedDiscountsTotal',
            'receivablesTotal',
            'totalBookings',
            'avgRating',
            'period',
            'dateType',
            'dateFrom',
            'dateTo',
            'revenueChoice',
            'revenueRange',
            'revenueChartTitle',
            'dateTypeLabel',
            'revenueHasData',
            'salesPayments',
            'paymentDetails',
            'reservationRows',
            'cancelledAmount',
            'cancelledCount',
            'lossAmount',
            'stayStats',
            'bookingStatusCounts',
            'paymentStatusCounts',
            'currentlyStayingBookings',
            'currentlyStayingGuestCount',
            'currentMonthTotalGuests',
            'currentMonthBookingCount',
            'currentMonthRoomGuests',
            'currentMonthCottageGuests',
            'returningGuests',
            'salesBreakdownData',
            'peakSales'
        ));
    }

    /**
     * Money received in the report window, one row per receipt: [date, amount, payment id].
     * By payment date, each part counts on the day it was confirmed; by booking or arrival
     * date, everything received for the matching bookings counts.
     */
    protected function reportReceipts($from, $to, string $dateType)
    {
        $payments = Payment::query()->where('status', 'success');
        if ($dateType !== 'payment') {
            $this->applyReportPaymentDates($payments, $from, $to, $dateType);
        }

        $rows = $payments->get()->flatMap(fn(Payment $payment) => collect($payment->receipts())
            ->map(fn(array $row) => [$row[0], $row[1], $payment->id]));

        if ($dateType === 'payment' && $from && $to) {
            $rows = $rows->filter(fn(array $row) => $row[0]->between($from, $to));
        }

        return $rows->values();
    }

    /** Cancellation rate, average stay length and average rate per night for the bookings in the window. */
    protected function reportStayStats($bookings, int $cancelledCount): array
    {
        $kept = $bookings->where('status', '!=', Booking::STATUS_CANCELLED);
        $nightly = $kept->reject(fn(Booking $b) => $b->isHourly());
        $hourly = $kept->filter(fn(Booking $b) => $b->isHourly());
        $nights = (int) $nightly->sum(fn(Booking $b) => max(1, (int) $b->nights_count));

        return [
            'cancel_rate' => $bookings->count() > 0 ? round($cancelledCount / $bookings->count() * 100, 1) : 0,
            'avg_nights' => $nightly->count() > 0 ? round($nights / $nightly->count(), 1) : 0,
            'avg_hours' => $hourly->count() > 0 ? round($hourly->avg(fn(Booking $b) => (int) $b->hours_count), 1) : 0,
            'nightly_count' => $nightly->count(),
            'hourly_count' => $hourly->count(),
            'avg_rate' => $nights > 0 ? round((float) $nightly->sum('total_amount') / $nights, 2) : 0,
        ];
    }

    /**
     * Hotel/PMS-style report window: presets + custom from/to + date type.
     *
     * @return array{
     *   period:string,dateType:string,dateTypeLabel:string,dateFrom:?string,dateTo:?string,
     *   from:\Carbon\Carbon|null,to:\Carbon\Carbon|null,group:string,
     *   revenueChoice:string,revenueRange:string,revenueChartTitle:string
     * }
     */
    protected function reportDateWindow(Request $request): array
    {
        $allowed = ['today', 'yesterday', 'week', 'last_week', 'month', 'last_month', 'six_months', 'year', 'all', 'custom'];
        $period = (string) $request->input('period', 'six_months');
        if (!in_array($period, $allowed, true)) {
            $period = 'six_months';
        }

        $dateType = (string) $request->input('date_type', 'payment');
        if (!in_array($dateType, ['payment', 'booking', 'arrival'], true)) {
            $dateType = 'payment';
        }

        $now = now();
        $from = null;
        $to = null;
        $group = 'day';

        if ($period === 'custom' || ($request->filled('date_from') && $request->filled('date_to') && !in_array($period, ['today', 'yesterday', 'week', 'last_week', 'month', 'last_month', 'six_months', 'year', 'all'], true))) {
            $period = 'custom';
            $from = \Carbon\Carbon::parse($request->input('date_from', $now->toDateString()))->startOfDay();
            $to = \Carbon\Carbon::parse($request->input('date_to', $now->toDateString()))->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            $group = $from->diffInDays($to) > 62 ? 'month' : 'day';
        } else {
            [$from, $to, $group] = match ($period) {
                'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'day'],
                'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay(), 'day'],
                'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek(), 'day'],
                'last_week' => [$now->copy()->subWeek()->startOfWeek(), $now->copy()->subWeek()->endOfWeek(), 'day'],
                'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'day'],
                'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth(), 'day'],
                'six_months' => [$now->copy()->subMonths(5)->startOfMonth(), $now->copy()->endOfMonth(), 'month'],
                'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear(), 'month'],
                default => [null, null, 'month'],
            };
        }

        $dateTypeLabel = match ($dateType) {
            'booking' => 'Booking date',
            'arrival' => 'Arrival (check-in) date',
            default => 'Payment date',
        };

        $revenueChoice = match ($period) {
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'week' => 'This week',
            'last_week' => 'Last week',
            'month' => 'This month',
            'last_month' => 'Last month',
            'six_months' => 'Last 6 months',
            'year' => 'This year',
            'custom' => 'Custom range',
            default => 'All time',
        };

        $revenueRange = $from && $to
            ? ($from->isSameDay($to)
                ? $from->format('m/d/Y')
                : $from->format('m/d/Y') . ' – ' . $to->format('m/d/Y'))
            : 'All recorded activity';

        $revenueChartTitle = match ($period) {
            'today', 'yesterday' => 'Daily revenue',
            'week', 'last_week' => 'Weekly revenue',
            'month', 'last_month' => 'Monthly revenue',
            'six_months' => 'Revenue',
            'year' => 'Yearly revenue',
            'custom' => 'Revenue for selected dates',
            default => 'Revenue over time',
        };

        return [
            'period' => $period,
            'dateType' => $dateType,
            'dateTypeLabel' => $dateTypeLabel,
            'dateFrom' => $from?->toDateString(),
            'dateTo' => $to?->toDateString(),
            'from' => $from,
            'to' => $to,
            'group' => $group,
            'revenueChoice' => $revenueChoice,
            'revenueRange' => $revenueRange,
            'revenueChartTitle' => $revenueChartTitle,
        ];
    }

    /** @deprecated Keep for older callers that still pass a period string. */
    protected function reportRevenueWindow(string $period): array
    {
        $request = request()->merge(['period' => $period]);
        $w = $this->reportDateWindow($request);

        return [$w['period'], $w['from'], $w['to'], $w['group'], $w['revenueChoice'], $w['revenueRange'], $w['revenueChartTitle']];
    }

    protected function applyReportPaymentDates($query, $from, $to, string $dateType): void
    {
        if (!$from || !$to) {
            return;
        }

        if ($dateType === 'payment') {
            $table = $query->getModel()->getTable();
            $query->whereRaw("coalesce({$table}.paid_at, {$table}.created_at) between ? and ?", [$from->toDateTimeString(), $to->toDateTimeString()]);

            return;
        }

        $query->whereHas('booking', function ($q) use ($from, $to, $dateType) {
            $this->applyReportBookingDates($q, $from, $to, $dateType);
        });
    }

    protected function applyReportBookingDates($query, $from, $to, string $dateType): void
    {
        if (!$from || !$to) {
            return;
        }

        $table = $query->getModel()->getTable();

        if ($dateType === 'arrival') {
            $query->whereDate($table . '.check_in_date', '>=', $from->toDateString())
                ->whereDate($table . '.check_in_date', '<=', $to->toDateString());

            return;
        }

        // booking date (and payment→booking fallback)
        $query->whereBetween($table . '.created_at', [$from, $to]);
    }

    protected function reportRefundedTotal($from, $to, string $dateType): float
    {
        $payments = Payment::query()
            ->where(function ($q) {
                $q->where('status', 'refunded')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'success')->whereNotNull('metadata');
                    });
            })
            ->with('booking')
            ->get();

        $total = 0.0;
        $countedPaymentIds = [];
        foreach ($payments as $payment) {
            $sent = $payment->refundSent();
            $refundAmt = $sent
                ? (float) ($sent['amount'] ?? 0)
                : ($payment->status === 'refunded' ? (float) ($payment->metadata['refund_amount'] ?? $payment->amount) : 0.0);
            if ($refundAmt <= 0.004) {
                continue;
            }
            if ($from && $to) {
                $refDate = null;
                if ($dateType === 'payment') {
                    $rawAt = $sent['at'] ?? ($payment->metadata['refunded_at'] ?? null);
                    $refDate = $rawAt ? \Carbon\Carbon::parse($rawAt) : ($payment->paid_at ?? $payment->created_at);
                } elseif ($dateType === 'arrival' && $payment->booking) {
                    $refDate = $payment->booking->checkInDate();
                } elseif ($payment->booking) {
                    $refDate = $payment->booking->created_at;
                }
                if ($refDate && ! $refDate->between($from, $to)) {
                    continue;
                }
            }
            $total += $refundAmt;
            $countedPaymentIds[$payment->id] = true;
        }

        // Also include completed RefundRequest rows whose payment was not already counted above
        if (\App\Models\RefundRequest::ready()) {
            $refundReqs = \App\Models\RefundRequest::query()
                ->whereIn('status', [\App\Models\RefundRequest::STATUS_REFUNDED, 'completed'])
                ->with('booking')
                ->get();
            foreach ($refundReqs as $rr) {
                if ($rr->payment_id && isset($countedPaymentIds[$rr->payment_id])) {
                    continue;
                }
                $amt = (float) ($rr->approved_amount ?: $rr->refund_amount);
                if ($amt <= 0.004) {
                    continue;
                }
                if ($from && $to) {
                    $refDate = match ($dateType) {
                        'arrival' => $rr->booking?->checkInDate(),
                        'booking' => $rr->booking?->created_at,
                        default => $rr->refunded_at ?? $rr->completed_at ?? $rr->updated_at,
                    };
                    if ($refDate && ! $refDate->between($from, $to)) {
                        continue;
                    }
                }
                $total += $amt;
            }
        }

        return round($total, 2);
    }

    /** @param \Illuminate\Support\Collection $receipts rows of [date, amount, ...] from reportReceipts() */
    protected function reportRevenueSeries($receipts, string $group, $from, $to)
    {
        $format = $group === 'day' ? 'Y-m-d' : 'Y-m';
        $rows = $receipts
            ->groupBy(fn(array $row) => $row[0]->format($format))
            ->map(fn($bucket) => round($bucket->sum(fn(array $row) => $row[1]), 2))
            ->sortKeys();
        $points = [];

        if ($group === 'day' && $from && $to) {
            for ($cursor = $from->copy()->startOfDay(); $cursor->lte($to); $cursor->addDay()) {
                $key = $cursor->format('Y-m-d');
                $points[] = (object) ['month' => $cursor->format('m/d/Y'), 'total' => (float) ($rows[$key] ?? 0)];
            }
        } elseif ($from && $to) {
            for ($cursor = $from->copy()->startOfMonth(); $cursor->lte($to); $cursor->addMonth()) {
                $key = $cursor->format('Y-m');
                $points[] = (object) ['month' => $cursor->format('m/Y'), 'total' => (float) ($rows[$key] ?? 0)];
            }
        } else {
            foreach ($rows as $key => $total) {
                $label = strlen((string) $key) === 7
                    ? \Carbon\Carbon::createFromFormat('Y-m', $key)->format('m/Y')
                    : (string) $key;
                $points[] = (object) ['month' => $label, 'total' => (float) $total];
            }
        }

        return collect($points);
    }

    public function exportPdf(Request $request)
    {
        $section = $this->reportExportSection($request);
        $bundle = $this->reportExportBundle($request);

        if ($section !== 'full') {
            $pdf = Pdf::loadView('pdf.report-section', array_merge($bundle, [
                'section' => $section,
                'sectionTitle' => $this->reportSectionTitle($section),
            ]));

            return $pdf->download('talisay-' . $section . '-report.pdf');
        }

        $pdf = Pdf::loadView('pdf.report', $bundle);

        return $pdf->download('talisay-resort-analytics-report.pdf');
    }

    protected function reportExportSection(Request $request): string
    {
        $section = (string) $request->input('section', 'full');

        return in_array($section, ['full', 'sales', 'bookings', 'payments'], true) ? $section : 'full';
    }

    protected function reportSectionTitle(string $section): string
    {
        return match ($section) {
            'sales' => 'Sales Report',
            'bookings' => 'Reservations Report',
            'payments' => 'Payments & Losses Report',
            default => 'Full Analytics Report',
        };
    }

    protected function reportExportBundle(Request $request): array
    {
        $window = $this->reportDateWindow($request);
        $from = $window['from'];
        $to = $window['to'];
        $group = $window['group'];
        $dateType = $window['dateType'];
        $period = $window['period'];
        $revenueRange = $window['revenueRange'];
        $dateFrom = $window['dateFrom'] ?? now()->subDays(30)->toDateString();
        $dateTo = $window['dateTo'] ?? now()->toDateString();

        $receipts = $this->reportReceipts($from, $to, $dateType);
        $totalRevenue = round($receipts->sum(fn($row) => $row[1]), 2);
        $monthlyRevenue = $this->reportRevenueSeries($receipts, $group, $from, $to);

        $pendingQuery = Payment::query()->where('status', 'pending');
        $failedQuery = Payment::query()->where('status', 'failed');
        $this->applyReportPaymentDates($pendingQuery, $from, $to, $dateType);
        $this->applyReportPaymentDates($failedQuery, $from, $to, $dateType);
        $pendingAmount = (clone $pendingQuery)->sum('amount');
        $failedAmount = (clone $failedQuery)->sum('amount');
        $refundedAmount = $this->reportRefundedTotal($from, $to, $dateType);

        $dailyOccupancy = CapacitySchedule::whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date')
            ->get()
            ->map(function ($c) {
                $max = CapacitySchedule::visitorCap();

                return [
                    'date' => $c->date->format('Y-m-d'),
                    'current_count' => $c->current_count,
                    'max_capacity' => $max,
                    'utilization' => $max > 0 ? round(min(100, $c->current_count / $max * 100), 1) : 0,
                ];
            });

        $averageOccupancy = round($dailyOccupancy->avg('utilization') ?? 0, 1);
        $stayStatuses = ['paid', 'checked_in', 'checked_out', 'completed'];
        $popularAccommodations = AccommodationUnit::withCount([
            'bookings' => function ($q) use ($stayStatuses, $from, $to, $dateType) {
                $q->whereIn('status', $stayStatuses);
                $this->applyReportBookingDates($q, $from, $to, $dateType === 'payment' ? 'booking' : $dateType);
            }
        ])->orderByDesc('bookings_count')->take(10)->get();

        $reviewsQuery = Review::approved()
            ->when($from && $to, fn($q) => $q->whereBetween('created_at', [$from, $to]));
        $averageRating = round($reviewsQuery->avg('rating') ?? 0, 1);
        $totalReviews = (clone $reviewsQuery)->count();

        $salesPayments = Payment::query()
            ->whereKey($receipts->pluck(2)->unique()->all())
            ->with(['booking.user', 'booking.accommodationUnit'])
            ->orderByDesc(DB::raw('coalesce(paid_at, created_at)'))
            ->limit(200)
            ->get();

        $paymentDetails = Payment::query()
            ->with(['booking.user', 'booking.accommodationUnit']);
        $this->applyReportPaymentDates($paymentDetails, $from, $to, $dateType);
        $paymentDetails = $paymentDetails->latest()->limit(200)->get();

        $reservationRows = Booking::query()
            ->with(['user', 'accommodationUnit', 'payment']);
        $this->applyReportBookingDates($reservationRows, $from, $to, $dateType === 'payment' ? 'booking' : $dateType);
        $reservationRows = $reservationRows->latest()->limit(200)->get();

        $cancelledAmount = (float) $reservationRows->where('status', Booking::STATUS_CANCELLED)->sum('total_amount');
        $cancelledCount = $reservationRows->where('status', Booking::STATUS_CANCELLED)->count();
        $lossAmount = round((float) $refundedAmount, 2);
        $stayStats = $this->reportStayStats($reservationRows, $cancelledCount);

        return array_merge($window, compact(
            'totalRevenue',
            'pendingAmount',
            'failedAmount',
            'refundedAmount',
            'monthlyRevenue',
            'dailyOccupancy',
            'averageOccupancy',
            'popularAccommodations',
            'averageRating',
            'totalReviews',
            'salesPayments',
            'paymentDetails',
            'reservationRows',
            'cancelledAmount',
            'cancelledCount',
            'lossAmount',
            'stayStats',
            'revenueRange',
            'period'
        ));
    }

    public function exportExcel(Request $request)
    {
        $section = $this->reportExportSection($request);
        $bundle = $this->reportExportBundle($request);
        $filename = $section === 'full'
            ? 'talisay-analytics-report.csv'
            : 'talisay-' . $section . '-report.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($section, $bundle) {
            $file = fopen('php://output', 'w');
            $title = $this->reportSectionTitle($section);

            fputcsv($file, ['Talisay Beach Resort — ' . $title]);
            fputcsv($file, ['Period', $bundle['revenueRange'] ?? '']);
            fputcsv($file, ['Generated On', now()->format('Y-m-d H:i:s')]);
            fputcsv($file, []);

            if ($section === 'full' || $section === 'sales') {
                fputcsv($file, ['Sales Summary']);
                fputcsv($file, ['Revenue received', $bundle['totalRevenue']]);
                fputcsv($file, []);
                fputcsv($file, ['Sales Report (confirmed payments)']);
                fputcsv($file, ['Paid on', 'Reference', 'Guest', 'Unit', 'Method', 'Amount (PHP)', 'Status']);
                foreach ($bundle['salesPayments'] as $payment) {
                    fputcsv($file, [
                        optional($payment->paid_at ?? $payment->created_at)->format('Y-m-d H:i'),
                        $payment->booking?->reference_no ?? '—',
                        $payment->booking?->user?->name ?? 'Guest',
                        $payment->booking?->accommodationUnit?->unit_number ?? '—',
                        $payment->gateway ?: ($payment->payment_channel ?: '—'),
                        $payment->amount,
                        $payment->status,
                    ]);
                }
                fputcsv($file, []);
            }

            if ($section === 'full' || $section === 'bookings') {
                fputcsv($file, ['Reservations Report']);
                fputcsv($file, ['Date', 'Reference', 'Guest', 'Unit', 'Check-in', 'Check-out', 'Guests', 'Total (PHP)', 'Status']);
                foreach ($bundle['reservationRows'] as $booking) {
                    fputcsv($file, [
                        optional($booking->created_at)->format('Y-m-d H:i'),
                        $booking->reference_no,
                        $booking->user?->name ?? 'Guest',
                        $booking->accommodationUnit?->unit_number ?? ($booking->booking_type === 'special_resort' ? 'Exclusive resort' : '—'),
                        optional($booking->check_in_date)->format('Y-m-d'),
                        optional($booking->check_out_date)->format('Y-m-d'),
                        $booking->guests_count,
                        $booking->total_amount,
                        $booking->status,
                    ]);
                }
                fputcsv($file, []);
            }

            if ($section === 'full' || $section === 'payments') {
                fputcsv($file, ['Payments & Losses']);
                fputcsv($file, ['Pending', $bundle['pendingAmount']]);
                fputcsv($file, ['Failed (never received)', $bundle['failedAmount']]);
                fputcsv($file, ['Refunded to guests', $bundle['refundedAmount']]);
                fputcsv($file, ['Cancelled booking value', $bundle['cancelledAmount']]);
                fputcsv($file, ['Cancellation rate (%)', $bundle['stayStats']['cancel_rate']]);
                fputcsv($file, ['Average nights per stay', $bundle['stayStats']['avg_nights']]);
                fputcsv($file, ['Average rate per night (PHP)', $bundle['stayStats']['avg_rate']]);
                fputcsv($file, []);
                fputcsv($file, ['Payment Details']);
                fputcsv($file, ['Date', 'Reference', 'Guest', 'Method', 'Amount (PHP)', 'Status', 'Refund note']);
                foreach ($bundle['paymentDetails'] as $payment) {
                    $refund = $payment->refundSent();
                    fputcsv($file, [
                        optional($payment->created_at)->format('Y-m-d H:i'),
                        $payment->booking?->reference_no ?? '—',
                        $payment->booking?->user?->name ?? 'Guest',
                        $payment->gateway ?: ($payment->payment_channel ?: '—'),
                        $payment->amount,
                        $payment->status,
                        $refund['note'] ?? ($payment->metadata['refund_amount'] ?? ''),
                    ]);
                }
                fputcsv($file, []);
            }

            if ($section === 'full') {
                fputcsv($file, ['Resort Occupancy Logs']);
                fputcsv($file, ['Date', 'Booked Count', 'Cap Slots Limit', 'Utilization Rate (%)']);
                foreach ($bundle['dailyOccupancy'] as $day) {
                    fputcsv($file, [
                        $day['date'],
                        $day['current_count'],
                        $day['max_capacity'],
                        $day['utilization'],
                    ]);
                }
                fputcsv($file, []);

                fputcsv($file, ['Popular Rooms and Cottages']);
                fputcsv($file, ['Unit Number', 'Type', 'Nightly Rate', 'Max Occupancy', 'Confirmed Bookings']);
                foreach ($bundle['popularAccommodations'] as $unit) {
                    fputcsv($file, [
                        $unit->unit_number,
                        $unit->type_label . ' (' . $unit->variant_label . ')',
                        $unit->price_per_night,
                        $unit->max_occupancy,
                        $unit->bookings_count,
                    ]);
                }
            }

            fclose($file);
        }, 200, $headers);
    }

    // ─── User Logic ───────────────────────────────────────────
    public function usersIndex(Request $request)
    {
        // The user list lives inside System Settings > User Accounts tab
        return redirect()->route('maintenance.section', array_merge(['section' => 'accounts'], $request->only(['search', 'role', 'status', 'page'])));
    }

    public function userCreate()
    {
        return redirect()->route('maintenance.section', ['section' => 'accounts', 'action' => 'create']);
    }

    public function userShow(User $user)
    {
        return redirect()->route('maintenance.section', 'accounts');
    }

    public function userStore(Request $request)
    {
        $request->validate([
            'name' => SignupChecks::nameRules(true, null, true),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', User::uniqueActiveColumn('email'), SignupChecks::emailCheck(null, true)],
            'phone' => ['nullable', 'string', 'max:20', new \App\Rules\PhoneNumber],
            'password' => ['required', 'string', 'confirmed', SignupChecks::password()],
            'role' => 'required|in:admin,staff,tourist',
        ]);

        if ($request->role === 'admin' && User::where('role', 'admin')->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role' => 'Only one primary administrator account is allowed.',
            ]);
        }

        $newUser = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'is_active' => true,
        ] + ($request->role === 'staff' ? [
                'staff_id' => User::nextStaffId(),
                'account_status' => 'active',
                'duty_status' => 'available',
            ] : []));

        AuditLog::log('user_created', $newUser, null, ['role' => $newUser->role, 'created_by' => auth()->id()]);

        $message = "Account for \"{$newUser->name}\" created successfully.";
        if ($newUser->role === 'staff') {
            $message .= ' Set the job and permissions in Staff Role Management.';
        }

        return redirect()->route('maintenance.section', 'accounts')->with('success', $message);
    }

    /** Keep a staff member's account status in step with the active switch. */
    private function syncStaffAccountStatus(User $user): void
    {
        if ($user->role !== 'staff') {
            return;
        }

        $current = (string) $user->account_status;
        if ($user->is_active && !in_array($current, ['active', 'on_leave'], true)) {
            $user->account_status = 'active';
        } elseif (!$user->is_active && in_array($current, ['', 'active', 'on_leave'], true)) {
            $user->account_status = 'suspended';
        }

        if ($user->isDirty('account_status')) {
            $user->save();
        }
    }

    public function userEdit(User $user)
    {
        return redirect()->route('maintenance.section', 'accounts');
    }

    public function userUpdate(Request $request, User $user)
    {
        $request->validate([
            'name' => SignupChecks::nameRules(true, $user->name, true),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', User::uniqueActiveColumn('email', $user->id), SignupChecks::emailCheck($user->email, true)],
            'phone' => ['nullable', 'string', 'max:20', SignupChecks::ifChanged($user->phone, new \App\Rules\PhoneNumber)],
            'role' => 'required|in:admin,staff,tourist',
            'is_active' => 'nullable|boolean',
            'password' => ['nullable', 'string', 'confirmed', SignupChecks::password()],
        ]);

        if ($user->id === auth()->id() && !$request->boolean('is_active', false)) {
            return back()->withInput()->withErrors([
                'is_active' => 'You cannot deactivate your own administrative account.',
            ]);
        }

        if ($user->role === 'admin' && $request->role !== 'admin') {
            return back()->withInput()->withErrors([
                'role' => 'The administrator account must stay an administrator.',
            ]);
        }

        if ($request->role === 'admin' && $user->role !== 'admin' && User::where('role', 'admin')->exists()) {
            return back()->withInput()->withErrors([
                'role' => 'Only one primary administrator account is allowed.',
            ]);
        }

        $updateData = [
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'role' => $request->role,
            'is_active' => $request->boolean('is_active', false),
        ];

        if ($request->filled('password')) {
            $request->validate(['password' => ['string', 'confirmed', SignupChecks::password()]]);
            $updateData['password'] = Hash::make($request->password);
        }

        if ($updateData['role'] === 'staff' && !$user->staff_id) {
            $updateData['staff_id'] = User::nextStaffId();
        }

        $user->update($updateData);
        $this->syncStaffAccountStatus($user);

        AuditLog::log('user_updated', $user, null, [
            'user_id' => $user->id,
            'role' => $user->role,
            'updated_by' => auth()->id(),
        ]);

        return redirect()->route('maintenance.section', 'accounts')
            ->with('success', "Account for \"{$user->name}\" updated successfully.");
    }

    public function userDestroy(User $user)
    {
        $returnTo = request('return_to') === 'staff'
            ? redirect()->route('tasks.staff')
            : redirect()->route('maintenance.section', 'accounts');

        if ($user->id === auth()->id()) {
            return $returnTo->with('error', 'You cannot delete your own account.');
        }

        if ($user->role === 'admin') {
            return $returnTo->with('error', 'The administrator account cannot be deleted.');
        }

        $userName = $user->name;
        try {
            AuditLog::log('user_deleted', $user, null, ['user_id' => $user->id, 'deleted_by' => auth()->id()]);
            $user->retire();
        } catch (\Throwable $e) {
            report($e);

            return $returnTo->with('error', "Account for \"{$userName}\" could not be removed. Try again.");
        }

        return $returnTo->with('success', "Account for \"{$userName}\" was deleted. Its bookings and payments stay in the records.");
    }

    /** Brings back a deleted account. It stays suspended until an admin activates it. */
    public function userRestore(int $id)
    {
        $user = User::onlyTrashed()->findOrFail($id);

        if (User::where('email', $user->email)->exists()) {
            return redirect()->route('maintenance.section', ['section' => 'accounts', 'status' => 'deleted'])
                ->with('error', "Another account already uses {$user->email}, so \"{$user->name}\" cannot be restored.");
        }

        $user->restore();
        AuditLog::log('user_restored', $user, null, ['user_id' => $user->id, 'restored_by' => auth()->id()]);

        return redirect()->route('maintenance.section', ['section' => 'accounts', 'search' => $user->email])
            ->with('success', "Account for \"{$user->name}\" was restored. It stays suspended until you activate it.");
    }

    public function userToggleStatus(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('maintenance.section', 'accounts')
                ->with('error', 'You cannot suspend your own account.');
        }

        $user->is_active = !$user->is_active;
        $user->save();
        $this->syncStaffAccountStatus($user);

        AuditLog::log('user_status_updated', $user, null, [
            'user_id' => $user->id,
            'is_active' => $user->is_active,
        ]);

        $statusStr = $user->is_active ? 'activated' : 'suspended';
        return redirect()->route('maintenance.section', 'accounts')
            ->with('success', "Account for \"{$user->name}\" has been {$statusStr}.");
    }

    public function userResetPassword(Request $request, User $user)
    {
        $request->validate([
            'password' => ['required', 'string', 'confirmed', SignupChecks::password()],
        ]);

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        AuditLog::log('user_password_reset', $user, null, ['user_id' => $user->id, 'reset_by' => auth()->id()]);

        return redirect()->route('maintenance.section', 'accounts')
            ->with('success', "Password for \"{$user->name}\" has been reset successfully.");
    }

    // ─── Profile Logic ────────────────────────────────────────
    public function profileShow()
    {
        $user = auth()->user();
        $verifier = app(AccountChangeVerifier::class);
        $pending = [
            'pendingContact' => $verifier->describe($user, 'contact'),
            'pendingPassword' => $verifier->describe($user, 'password'),
        ];

        if ($user && $user->isTourist()) {
            return view('profile.client', $pending + [
                'resortInfo' => $this->clientResortInfo(),
            ]);
        }

        return view('profile.show', $pending);
    }

    /** Contact details the public client layout needs in the nav, footer, and chatbot. */
    protected function clientResortInfo(): array
    {
        $clock = function (?string $value, string $fallback): string {
            try {
                return \Carbon\Carbon::createFromFormat('H:i', (string) $value)->format('g:i A');
            } catch (\Throwable) {
                return $fallback;
            }
        };

        return [
            'name' => setting('resort_name', 'Talisay Beach Resort'),
            'email' => setting('contact_email', 'info@talisayresort.com'),
            'phone' => setting('contact_phone', ''),
            'hotline' => \App\Support\ResortPolicy::hotline(),
            'address' => setting('resort_address', 'Barangay Maslug, Baybay City, Leyte'),
            'opens' => $clock(setting('opening_time', '06:00'), '6:00 AM'),
            'closes' => $clock(setting('closing_time', '22:00'), '10:00 PM'),
            'late_refund' => (int) setting('late_cancellation_refund_percent', 50),
            'same_day' => (int) setting('same_day_cancellation_refund', 0),
            'gcash_name' => setting('gcash_name', 'Talisay Beach Resort'),
        ];
    }

    public function profileUpdate(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'name' => SignupChecks::nameRules(true, $user->name),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', User::uniqueActiveColumn('email', $user->id), SignupChecks::emailCheck($user->email)],
            'phone' => ['nullable', 'string', 'max:20', SignupChecks::ifChanged($user->phone, new \App\Rules\PhoneNumber)],
            'avatar' => 'nullable|image|max:2048',
        ]);

        $data = $request->only('name');

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update($data);

        $verifier = app(AccountChangeVerifier::class);
        $pending = $verifier->startContact($user, $request->only('email', 'phone'));
        if ($pending) {
            return back()->with('code_for', 'contact')->with('success', 'Profile saved. To finish changing your ' . $verifier->what('contact', $pending->payload)
                . ', enter the 6-digit code we emailed to ' . AccountChangeVerifier::mask($pending->sent_to) . '.');
        }

        return back()->with('success', 'Profile updated successfully.');
    }

    public function profileVerifyChange(Request $request)
    {
        $data = $request->validate([
            'purpose' => 'required|in:' . implode(',', AccountChangeVerifier::PURPOSES),
            'code' => 'required|string|max:12',
        ], ['code.required' => 'Enter the 6-digit code from the email.']);

        $what = app(AccountChangeVerifier::class)->confirm($request->user(), $data['purpose'], $data['code']);

        return redirect()->route('profile.show')->with('success', 'Your ' . $what . ' ' . (str_contains($what, ' and ') ? 'were' : 'was') . ' changed.');
    }

    public function profileResendCode(Request $request)
    {
        $data = $request->validate(['purpose' => 'required|in:' . implode(',', AccountChangeVerifier::PURPOSES)]);
        $row = app(AccountChangeVerifier::class)->resend($request->user(), $data['purpose']);

        return back()->with('code_for', $data['purpose'])->with('success', 'A new code was sent to ' . AccountChangeVerifier::mask($row->sent_to) . '.');
    }

    public function profileCancelChange(Request $request)
    {
        $data = $request->validate(['purpose' => 'required|in:' . implode(',', AccountChangeVerifier::PURPOSES)]);
        app(AccountChangeVerifier::class)->cancel($request->user(), $data['purpose']);

        return back()->with('success', $data['purpose'] === 'password' ? 'The password change was cancelled.' : 'The email and phone change was cancelled.');
    }

    public function profileDestroyAvatar(Request $request)
    {
        $user = $request->user();

        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
            $user->update(['avatar' => null]);
        }

        return back()->with('success', 'Profile picture removed successfully.');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => 'bail|required|string|current_password',
            'password' => ['required', 'string', 'confirmed', SignupChecks::password()],
        ]);

        $pending = app(AccountChangeVerifier::class)->startPassword($user, $request->password);

        return back()->with('code_for', 'password')->with('success', 'To finish changing your password, enter the 6-digit code we emailed to ' . AccountChangeVerifier::mask($pending->sent_to) . '.');
    }

    // ─── Settings Logic ───────────────────────────────────────
    /** Tabs that live under Utilities instead of Settings. */
    public const UTILITY_TABS = ['resort', 'property', 'downpayment', 'resort_policies', 'hours', 'arrivals', 'holds'];

    public function settingsIndex(?Request $request = null)
    {
        $request = $request ?? request();
        $tab = (string) $request->query('tab', '');
        if (in_array($tab, self::UTILITY_TABS, true)) {
            return redirect()->route('utilities.index', ['tab' => $tab]);
        }

        return view('settings.index', $this->settingsViewData($request) + ['settingsMode' => 'settings']);
    }

    public function utilitiesIndex(?Request $request = null)
    {
        return view('settings.index', $this->settingsViewData($request) + ['settingsMode' => 'utilities']);
    }

    public function settingsViewData(?Request $request = null): array
    {
        $request = $request ?? request();
        $settings = SystemSetting::all()->pluck('value', 'key');

        $query = $request->input('status') === 'deleted' ? User::onlyTrashed() : User::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status') && $request->status !== 'deleted') {
            $query->where('is_active', $request->status === 'active');
        }

        $users = $query->withCount(['bookings', 'reviews'])->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        $totalUsers = User::count();
        $adminCount = User::where('role', 'admin')->count();
        $staffCount = User::where('role', 'staff')->count();
        $touristCount = User::where('role', 'tourist')->count();
        $activeCount = User::where('is_active', true)->count();
        $inactiveCount = User::where('is_active', false)->count();
        $deletedCount = User::onlyTrashed()->count();

        $chatbotConfig = ChatbotConfig::current();
        /** @var ChatbotAIService $aiService */
        $aiService = app(ChatbotAIService::class);
        $aiProviders = $aiService->getProviders();
        $taxConfig = app(\App\Services\Tax\TaxConfigurationService::class)->current();

        $auditLogs = null;
        $auditActors = collect();
        $auditCategories = AuditLog::categories();
        $auditStats = [
            'total' => 0,
            'today' => 0,
            'bookings_payments' => 0,
            'inventory_settings' => 0,
        ];

        if ($request->query('tab') === 'history' && auth()->user()?->isAdmin()) {
            $historyQuery = AuditLog::query()
                ->with('user:id,name,email,role')
                ->whereNotIn('action', ['user_login', 'user_logout'])
                ->whereHas('user', function ($uq) {
                    $uq->withTrashed()->whereIn('role', ['admin', 'staff']);
                });

            $hSearch = trim((string) $request->query('h_search', ''));
            if ($hSearch !== '') {
                $historyQuery->where(function ($q) use ($hSearch) {
                    $q->where('action', 'like', "%{$hSearch}%")
                        ->orWhere('model_type', 'like', "%{$hSearch}%")
                        ->orWhere('model_id', 'like', "%{$hSearch}%")
                        ->orWhere('old_values', 'like', "%{$hSearch}%")
                        ->orWhere('new_values', 'like', "%{$hSearch}%")
                        ->orWhereHas('user', function ($uq) use ($hSearch) {
                            $uq->withTrashed()
                                ->where('name', 'like', "%{$hSearch}%")
                                ->orWhere('email', 'like', "%{$hSearch}%");
                        });
                });
            }

            $hCategory = (string) $request->query('h_category', '');
            if ($hCategory !== '' && array_key_exists($hCategory, $auditCategories)) {
                $historyQuery->inCategory($hCategory);
            }

            $hActor = (string) $request->query('h_actor', '');
            if (ctype_digit($hActor)) {
                $historyQuery->where('user_id', (int) $hActor);
            }

            $hDate = (string) $request->query('h_date', '');
            if ($hDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hDate)) {
                $historyQuery->whereDate('created_at', $hDate);
            }

            $auditLogs = $historyQuery
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'h_page')
                ->withQueryString();

            $auditActors = User::withTrashed()
                ->whereIn('role', ['admin', 'staff'])
                ->orderBy('role')
                ->orderBy('name')
                ->get(['id', 'name', 'role', 'email']);
        }

        return compact(
            'settings',
            'users',
            'totalUsers',
            'adminCount',
            'staffCount',
            'touristCount',
            'activeCount',
            'inactiveCount',
            'deletedCount',
            'chatbotConfig',
            'aiProviders',
            'taxConfig',
            'auditLogs',
            'auditActors',
            'auditCategories',
            'auditStats'
        );
    }

    public function settingsUpdate(Request $request)
    {
        $request->validate(SystemSetting::validationRules(), SystemSetting::validationMessages());

        $incoming = $request->input('settings', []);
        $opens = $incoming['opening_time'] ?? SystemSetting::get('opening_time', '06:00');
        $closes = $incoming['closing_time'] ?? SystemSetting::get('closing_time', '22:00');
        if ((isset($incoming['opening_time']) || isset($incoming['closing_time'])) && (string) $closes <= (string) $opens) {
            return back()->withErrors(['settings.closing_time' => 'Closing time must be later than opening time.'])->withInput();
        }
        $fullHours = (int) ($incoming['full_refund_hours'] ?? SystemSetting::get('full_refund_hours', 48));
        $lateHours = (int) ($incoming['late_refund_hours'] ?? SystemSetting::get('late_refund_hours', 24));
        if ((isset($incoming['full_refund_hours']) || isset($incoming['late_refund_hours'])) && $lateHours >= $fullHours) {
            return back()->withErrors(['settings.late_refund_hours' => 'The partial refund window must be shorter than the full refund cutoff.'])->withInput();
        }

        $secretKeys = ['stripe_secret', 'stripe_webhook_secret'];
        $clearable = ['public_hotline', 'cancellation_policy_note', 'resort_policies', 'terms_extra', 'about_story', 'about_vision', 'about_mission', 'access_instructions', 'exclusive_nightly_rate', 'exclusive_occasions', 'down_payment_policy_title', 'down_payment_policy_notice', 'down_payment_balance_rule', 'down_payment_policy_rules'];
        $saved = [];
        $previous = [];

        foreach ($incoming as $key => $value) {
            if ($value === null && in_array($key, $clearable, true)) {
                $value = '';
            }
            if ($value === null) {
                continue;
            }
            if (in_array($key, $secretKeys, true) && (trim((string) $value) === '' || str_contains((string) $value, '•'))) {
                continue;
            }
            if ($key === 'ui_locale' && !\App\Support\UiLocales::allows((string) $value)) {
                continue;
            }
            $oldVal = SystemSetting::get($key);
            SystemSetting::set($key, $value);
            $isSecret = in_array($key, $secretKeys, true);
            $saved[$key] = $isSecret ? '[redacted]' : $value;
            if ((string) ($oldVal ?? '') !== (string) $value) {
                $previous[$key] = $isSecret ? '[redacted]' : $oldVal;
            }
        }

        if (array_key_exists('daily_visitor_cap', $saved)) {
            \App\Models\CapacitySchedule::query()->update([
                'max_capacity' => \App\Models\CapacitySchedule::visitorCap(),
            ]);
        }

        SystemSetting::clearMemo();
        \App\Support\Realtime::bump('bookings', 'payments', 'capacity');

        AuditLog::log('settings_updated', null, $previous ?: null, $saved);

        if ($request->input('return_section') === 'exclusive') {
            return redirect()->route('maintenance.section', 'exclusive')->with('success', __('Exclusive booking updated.'));
        }

        $tab = (string) $request->input('tab', '');
        $allowedTabs = ['appearance', 'resort', 'property', 'downpayment', 'resort_policies', 'hours', 'arrivals', 'holds', 'requests', 'engine', 'policies', 'privacy', 'notices'];
        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'property';
        }

        if (in_array($tab, self::UTILITY_TABS, true)) {
            return redirect()->route('utilities.index', ['tab' => $tab])->with('success', __('Utilities updated successfully.'));
        }

        return redirect()->route('settings.index', ['tab' => $tab])->with('success', __('Settings updated successfully.'));
    }

    public function settingsUpdateChatbot(Request $request)
    {
        $request->validate([
            'provider' => 'required|string|in:gemini,openai,anthropic,custom',
            'model' => 'required|string|max:150',
            'api_key' => 'nullable|string|max:500',
            'api_endpoint' => 'nullable|string|max:500',
            'temperature' => 'required|numeric|min:0|max:2',
            'max_tokens' => 'required|integer|min:50|max:8000',
            'response_language' => 'required|string|in:en,fil,ceb,auto',
            'personality' => 'required|string|in:friendly,professional,casual',
            'system_prompt' => 'nullable|string|max:5000',
            'welcome_message' => 'nullable|string|max:1000',
            'fallback_message' => 'nullable|string|max:1000',
            'chatbot_persona' => 'nullable|string|max:1000',
            'chatbot_custom_rules' => 'nullable|string|max:3000',
            'chatbot_announcement' => 'nullable|string|max:1000',
            'chatbot_chips' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        $isAdmin = $user?->isAdmin() ?? false;
        $canManage = $isAdmin || ($user?->hasPermission('chatbot', 'manage') ?? false);
        if (!$canManage) {
            abort(403);
        }

        $config = ChatbotConfig::current();

        if ($isAdmin) {
            $data = [
                'provider' => $request->provider,
                'model' => trim($request->model),
                'api_endpoint' => $request->api_endpoint ? trim($request->api_endpoint) : null,
                'temperature' => (float) $request->temperature,
                'max_tokens' => (int) $request->max_tokens,
                'is_enabled' => $request->boolean('is_enabled', false),
                'response_language' => $request->response_language,
                'personality' => $request->personality,
                'system_prompt' => $request->system_prompt,
                'welcome_message' => $request->welcome_message,
                'fallback_message' => $request->fallback_message,
            ];

            \App\Models\SystemSetting::set('ai_hide_contacts', $request->boolean('hide_contacts') ? '1' : '0');

            if ($request->boolean('remove_api_key')) {
                $data['api_key'] = null;
            } elseif ($request->filled('api_key')) {
                $newKey = trim($request->api_key);
                if (!str_contains($newKey, '••••')) {
                    $data['api_key'] = $newKey;
                }
            }

            $config->update($data);

            if ($request->filled('welcome_message')) {
                SystemSetting::set('chatbot_welcome', $request->welcome_message);
            }
            if ($request->filled('fallback_message')) {
                SystemSetting::set('chatbot_fallback', $request->fallback_message);
            }
        }

        SystemSetting::set('chatbot_persona', trim((string) $request->input('chatbot_persona', '')));
        SystemSetting::set('chatbot_custom_rules', trim((string) $request->input('chatbot_custom_rules', '')));
        SystemSetting::set('chatbot_announcement', trim((string) $request->input('chatbot_announcement', '')));
        SystemSetting::set('chatbot_chips', trim((string) $request->input('chatbot_chips', '')));

        AuditLog::log('chatbot_settings_updated', null, null, [
            'provider' => $config->provider,
            'model' => $config->model,
            'is_enabled' => $config->is_enabled,
            'knowledge' => true,
        ]);

        return redirect()->route('chatbot.index', ['tab' => 'assistant'])->with('success', 'AI assistant settings saved.');
    }

    public function settingsTestAiConnection(Request $request)
    {
        $request->validate([
            'provider' => 'required|string|in:gemini,openai,anthropic,custom',
            'model' => 'required|string|max:150',
            'api_key' => 'nullable|string|max:500',
            'api_endpoint' => 'nullable|string|max:500',
        ]);

        /** @var ChatbotAIService $aiService */
        $aiService = app(ChatbotAIService::class);
        $result = $aiService->testConnection(
            $request->provider,
            $request->api_key,
            $request->model,
            $request->api_endpoint
        );

        return response()->json($result);
    }

}
