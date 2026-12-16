<?php

namespace App\Http\Controllers;

use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\CapacitySchedule;
use App\Models\GalleryPhoto;
use App\Models\ResortActivity;
use App\Models\Review;
use App\Models\TourAsset;
use App\Support\BookingRules;
use App\Support\PortalSites;
use App\Support\ResortPolicy;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Public guest-facing pages: home, about, rooms, cottages, unit details, reviews, contact.
 * Nobody has to be logged in to read these. Booking links lead to the client log in.
 */
class PublicPagesController extends Controller
{
    public function home()
    {
        // Administrators and staff still open their own dashboards.
        // A signed-in guest stays on this page; it is the client home.
        if (auth()->check()) {
            $user = auth()->user();
            if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
                return redirect()->route('admin.dashboard');
            }
            if (method_exists($user, 'isStaff') && $user->isStaff()) {
                return redirect()->route('staff.dashboard');
            }
        }

        // Port 8001 keeps the original welcome screen for administrators and staff.
        // Port 8000 keeps the guest website.
        if (PortalSites::current() === 'staff') {
            return view('admin-welcome');
        }

        $units = $this->units();
        $tourAssets = TourAsset::active()->get();
        $tourVideo = $tourAssets->firstWhere('type', 'video');

        // Hero slideshow: resort gallery photos uploaded in File Maintenance -> Resort gallery.
        $heroSlides = GalleryPhoto::gallery()->ordered()->get()
            ->map(fn (GalleryPhoto $photo) => ['type' => 'image', 'src' => $photo->imageUrl()])
            ->filter(fn (array $slide) => filled($slide['src']))
            ->unique('src')
            ->values();

        // Separate Home Scrolling Gallery Strip photos (falls back to heroSlides if none uploaded yet).
        $stripSlides = GalleryPhoto::homeStrip()->ordered()->get()
            ->map(fn (GalleryPhoto $photo) => ['type' => 'image', 'src' => $photo->imageUrl()])
            ->filter(fn (array $slide) => filled($slide['src']))
            ->unique('src')
            ->values();

        return view('landing', $this->shared('home') + [
            'roomUnits'      => $units->where('unit_type', 'room')->values(),
            'cottageUnits'   => $units->where('unit_type', 'cottage')->values(),
            'heroSlides'     => $heroSlides,
            'stripSlides'    => $stripSlides,
            'tourVideoUrl'   => $this->tourVideoUrl($tourVideo),
            'tourVideoTitle' => $tourVideo->title ?? 'Talisay Beach Resort',
            'landingReviews' => $this->publicReviews()->take(12)->get(),
            'averageRating'  => $this->averageRating(),
            'reviewCount'    => Review::approved()->count(),
            'activities'     => ResortActivity::catalog(),
        ]);
    }

    public function about()
    {
        $units = $this->units();
        $tourAssets = TourAsset::active()->get();
        $tourVideo = $tourAssets->firstWhere('type', 'video');
        $stripGallery = GalleryPhoto::homeStrip()->ordered()->get();
        $aboutGallerySection = $stripGallery->isNotEmpty()
            ? GalleryPhoto::SECTION_HOME_STRIP
            : GalleryPhoto::SECTION_GALLERY;

        return view('public.about', $this->shared('about') + [
            'bannerImage'   => '/images/hero-landing.jpg',
            'galleryPhotos' => $stripGallery->isNotEmpty() ? $stripGallery : GalleryPhoto::gallery()->ordered()->get(),
            'galleryStamp'  => GalleryPhoto::stamp($aboutGallerySection),
            'tourScenes'   => $tourAssets,
            'tourVideoUrl' => $this->tourVideoUrl($tourVideo),
            'roomCount'    => $units->where('unit_type', 'room')->count(),
            'cottageCount' => $units->where('unit_type', 'cottage')->count(),
            'activities'   => ResortActivity::catalog(),
            'about'        => [
                'story'   => $this->text('about_story', setting('resort_name', 'Talisay Beach Resort').' is a family beach resort in '.setting('resort_address', 'Barangay Maslug, Baybay City, Leyte').'. Guests stay overnight in a room or cottage, spend a few hours by the water, and take a 360° tour of the grounds before they arrive.'),
                'vision'  => $this->text('about_vision', 'To be the most welcoming beach destination in Baybay City, where every guest finds rest, clean water, and a warm Leyteño welcome.'),
                'mission' => $this->text('about_mission', 'We are committed to safe, clean, and affordable stays by the sea, honest pricing by the night or by the hour, and a booking experience that is as simple on a phone as it is at the front desk.'),
            ],
        ]);
    }

    /**
     * The About gallery on its own. Answers 204 when the page already has the latest photos.
     */
    public function aboutGallery(Request $request)
    {
        $stripGallery = GalleryPhoto::homeStrip()->ordered()->get();
        $section = $stripGallery->isNotEmpty()
            ? GalleryPhoto::SECTION_HOME_STRIP
            : GalleryPhoto::SECTION_GALLERY;
        $stamp = GalleryPhoto::stamp($section);
        $headers = ['Cache-Control' => 'no-store', 'X-Gallery-Stamp' => $stamp];

        if ($request->query('stamp') === $stamp) {
            return response()->noContent(204, $headers);
        }

        return response()->view('public.partials.about-gallery', [
            'galleryPhotos' => $stripGallery->isNotEmpty() ? $stripGallery : GalleryPhoto::gallery()->ordered()->get(),
            'galleryStamp'  => $stamp,
        ], 200, $headers);
    }

    public function bookingHours()
    {
        return response()->json([
            'opening' => BookingRules::openingTime(),
            'closing' => BookingRules::closingTime(),
        ])->header('Cache-Control', 'no-store');
    }

    public function terms()
    {
        $methods = \App\Models\PaymentMethod::catalog();
        $paymentNames = $methods->pluck('name')->filter()->values()->all();
        $receiptUpload = $methods->contains(fn ($method) => in_array($method->kind, ['ewallet', 'bank', 'online'], true));

        return view('public.terms', $this->shared('terms') + [
            'paymentNames'      => $paymentNames,
            'receiptUpload'     => $receiptUpload,
            'bannerImage'       => '/images/hero-landing.jpg',
            'bookingsRules'     => ResortPolicy::bookingsRules(),
            'paymentsRules'     => ResortPolicy::paymentsRules($paymentNames, $receiptUpload),
            'cancellationRules' => ResortPolicy::cancellationRules(),
            'cancellationNote'  => ResortPolicy::cancellationNote(),
            'houseRules'        => ResortPolicy::houseRules(),
            'privacyRules'      => ResortPolicy::privacyRules(),
            'extraTerms'        => ResortPolicy::extraTerms(),
            'downPercent'       => BookingRules::downPaymentEnabled() ? BookingRules::downPaymentPercent() : 0,
            'downPolicyTitle'   => BookingRules::downPaymentPolicyTitle(),
            'downPolicyNotice'  => BookingRules::downPaymentPolicyNotice(),
            'downPolicyRules'   => BookingRules::downPaymentPolicyRules(),
            'holdMinutes'       => BookingRules::holdMinutes(),
            'graceMinutes'      => BookingRules::noShowGraceMinutes(),
            'retentionMonths'   => BookingRules::retentionMonths(),
            'checkIn'           => BookingRules::display(BookingRules::checkInTime()),
            'checkOut'          => BookingRules::display(BookingRules::checkOutTime()),
            'updatedAt'         => \App\Models\SystemSetting::query()
                ->whereIn('key', [
                    'terms_last_updated', 'terms_bookings_rules', 'terms_payments_rules',
                    'terms_cancellation_rules', 'terms_privacy_rules', 'resort_policies',
                    'cancellation_policy_note', 'terms_extra', 'full_refund_hours',
                    'late_refund_hours', 'late_cancellation_refund_percent',
                    'same_day_cancellation_refund', 'down_payment_required',
                    'down_payment_percent', 'down_payment_policy_title',
                    'down_payment_policy_notice', 'down_payment_balance_rule',
                    'down_payment_policy_rules',
                ])
                ->max('updated_at'),
        ]);
    }

    public function rooms()
    {
        return $this->unitList('room');
    }

    public function cottages()
    {
        return $this->unitList('cottage');
    }

    public function activities()
    {
        return view('public.activities', $this->shared('activities') + [
            'activities' => ResortActivity::catalog(),
            'bannerImage' => '/images/hero-landing.jpg',
        ]);
    }

    public function activity(ResortActivity $activity)
    {
        abort_unless($activity->is_active, 404);

        return view('public.activity', $this->shared('activities') + [
            'activity' => $activity,
            'others' => ResortActivity::catalog()->where('id', '!=', $activity->id)->take(3)->values(),
            'bannerImage' => '/images/hero-landing.jpg',
        ]);
    }

    public function unit(Request $request, AccommodationUnit $unit)
    {
        abort_unless($unit->is_available, 404);

        $back = (string) $request->query('back', '');
        $backToBooking = preg_match('#^/booking(\?[^\s\\\\]*)?$#', $back) && ! str_contains($back, '//') ? $back : null;
        $bookUrl = route('public.booking', ['unit' => $unit->id]);
        if ($backToBooking) {
            parse_str((string) parse_url($backToBooking, PHP_URL_QUERY), $search);
            unset($search['kind'], $search['room_style'], $search['cottage_style']);
            $bookUrl = route('public.booking', $search + ['unit' => $unit->id], false);
        }

        $similar = AccommodationUnit::available()
            ->where('id', '!=', $unit->id)
            ->where('unit_type', $unit->unit_type)
            ->orderBy('sort_order')->orderBy('unit_number')
            ->take(3)->get();

        $reviews = $this->publicReviews()
            ->whereHas('booking', fn ($q) => $q->where('accommodation_unit_id', $unit->id))
            ->take(6)->get();

        return view('public.unit', $this->shared($unit->unit_type === 'room' ? 'rooms' : 'cottages') + [
            'unit'    => $unit,
            'similar' => $similar,
            'reviews' => $reviews,
            'bookUrl' => $bookUrl,
            'backToBooking' => $backToBooking,
        ]);
    }

    public function reviews(Request $request)
    {
        $rating = (int) $request->query('rating', 0);
        $query = $this->publicReviews();
        if ($rating >= 1 && $rating <= 5) {
            $query->where('rating', $rating);
        }

        $counts = Review::approved()->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $user = $request->user();
        $canWriteReview = $user && Booking::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [Booking::STATUS_CHECKED_OUT, Booking::STATUS_COMPLETED])
            ->whereDoesntHave('review')
            ->exists();

        return view('public.reviews', $this->shared('reviews') + [
            'reviews'        => $query->paginate(12)->withQueryString(),
            'rating'         => $rating,
            'averageRating'  => $this->averageRating(),
            'reviewCount'    => Review::approved()->count(),
            'ratingCounts'   => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => (int) ($counts[$r] ?? 0)]),
            'canWriteReview' => $canWriteReview,
        ]);
    }

    public function booking(Request $request)
    {
        $allUnits = AccommodationUnit::query()
            ->orderByDesc('is_available')
            ->orderBy('sort_order')
            ->orderBy('unit_number')
            ->get();

        $units = $allUnits->map(function ($unit) {
            return [
                'id' => $unit->id,
                'name' => $unit->unit_number,
                'type' => $unit->type_label,
                'variant' => $unit->variant_label,
                'variantSlug' => (string) $unit->variant,
                'deluxe' => $unit->isDeluxeVariant(),
                'kind' => $unit->unit_type,
                'occupancy' => (int) $unit->max_occupancy,
                'totalOccupancy' => $unit->totalCapacityWithExtras(),
                'adults' => $unit->adultLimit(),
                'children' => $unit->childLimit(),
                'extraGuests' => $unit->extraGuestLimit(),
                'extraMaxAge' => $unit->extraGuestMaxAge(),
                'extraFee' => $unit->extraGuestFee(),
                'extraRuleLabel' => $unit->extraGuestRuleLabel(),
                'partyLabel' => $unit->partyLabel(),
                'beds' => $unit->bed_configuration ?: '',
                'night' => (float) $unit->price_per_night,
                'hour' => $unit->allowsHourly() ? $unit->hourlyRate() : null,
                'hourly' => $unit->allowsHourly(),
                'image' => $unit->first_image ? $this->storageUrl($unit->first_image) : null,
                'images' => collect($unit->images ?? [])->filter(fn ($path) => is_string($path) && $path !== '')
                    ->take(5)->map(fn ($path) => $this->storageUrl($path))->values()->all(),
                'description' => trim((string) ($unit->description ?? '')),
                'amenities' => collect($unit->amenities ?? [])->filter(fn ($item) => is_string($item) && trim($item) !== '')
                    ->map(fn ($item) => trim($item))->take(16)->values()->all(),
                'area' => $unit->floor_area_sqm,
                'isAvailable' => (bool) $unit->is_available,
                'unitStatus' => $unit->effectiveStatus(),
                'unitStatusLabel' => $unit->statusLabel(),
                'statusReason' => $unit->status_reason ?: '',
                'nextAvailable' => $unit->nextAvailableDate(),
                'ranges' => Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($unit->id)),
            ];
        })->values();

        $user = $request->user();
        $exclusive = Booking::exclusiveCopy();
        $activeDiscounts = \App\Models\Discount::ready()
            ? \App\Models\Discount::activeValid()->orderBy('name')->get()
            : collect();

        return view('public.booking', $this->shared('booking') + [
            'bannerImage' => '/images/hero-landing.jpg',
            'bookableActivities' => \App\Models\ResortActivity::bookable(),
            'activityUsage' => \App\Models\ResortActivity::upcomingUsage(),
            'activeDiscounts' => $activeDiscounts,
            'exclusiveNightlyRate' => app(\App\Services\BookingService::class)->exclusiveNightlyRate(),
            'exclusiveTitle' => $exclusive['title'],
            'exclusiveInformation' => $exclusive['information'],
            'visitorCap' => CapacitySchedule::visitorCap(),
            'bookingUnits' => $units,
            'roomVariants' => \App\Models\UnitVariant::forKind('room'),
            'cottageVariants' => \App\Models\UnitVariant::forKind('cottage'),
            'exclusiveBusy' => Booking::publicCalendarRanges(Booking::exclusiveBlockedRanges()),
            'fullResortDays' => Booking::publicCalendarRanges(Booking::fullResortRanges()),
            'checkOutTime' => \App\Support\BookingRules::checkOutTime(),
            'guestReady' => $user && method_exists($user, 'isTourist') && $user->isTourist(),
            'doneRef' => $request->query('done'),
            'doneBookings' => $this->doneBookings($request->query('done'), $user),
            'resumeUrl' => route('public.booking.resume'),
        ]);
    }

    public function bookingAvailability(Request $request, \App\Services\BookingAvailability $availability)
    {
        $all = AccommodationUnit::query()->get();
        $selection = $request->filled('check_in') ? $availability->selection($request) : null;
        $perUnit = $selection ? ['availability' => $all->mapWithKeys(
            fn (AccommodationUnit $unit) => [$unit->id => $availability->unit($unit, $selection)]
        )] : [];
        $units = $all->mapWithKeys(fn ($unit) => [
            (string) $unit->id => Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($unit->id)),
        ]);
        $unitStatuses = $all->mapWithKeys(fn ($unit) => [
            (string) $unit->id => [
                'isAvailable' => (bool) $unit->is_available,
                'unitStatus' => $unit->effectiveStatus(),
                'unitStatusLabel' => $unit->statusLabel(),
                'statusReason' => $unit->status_reason ?: '',
            ],
        ]);

        $tax = app(\App\Services\Tax\TaxConfigurationService::class)->current();
        $downEnabled = \App\Support\BookingRules::downPaymentEnabled();
        $downPct = $downEnabled ? \App\Support\BookingRules::downPaymentPercent() : 0;

        return response()->json([
            ...$perUnit,
            'units' => $units,
            'unitStatuses' => $unitStatuses,
            'exclusiveBusy' => Booking::publicCalendarRanges(Booking::exclusiveBlockedRanges()),
            'fullResortDays' => Booking::publicCalendarRanges(Booking::fullResortRanges()),
            'activityUsage' => \App\Models\ResortActivity::upcomingUsage(),
            'policy' => [
                'down_payment_enabled' => $downEnabled,
                'down_payment_percent' => $downPct,
                'down_payment_title' => \App\Support\BookingRules::downPaymentPolicyTitle(),
                'down_payment_notice' => \App\Support\BookingRules::downPaymentPolicyNotice(),
                'down_payment_rules' => \App\Support\BookingRules::downPaymentPolicyRules(),
                'child_free_policy_text' => \App\Support\BookingRules::childFreePolicyText(),
                'check_in_time' => \App\Support\BookingRules::checkInTime(),
                'check_out_time' => \App\Support\BookingRules::checkOutTime(),
                'opening_time' => \App\Support\BookingRules::openingTime(),
                'closing_time' => \App\Support\BookingRules::closingTime(),
                'min_nights' => \App\Support\BookingRules::minNights(),
                'hourly_stays_enabled' => \App\Support\BookingRules::hourlyStaysEnabled(),
                'hold_minutes' => \App\Support\BookingRules::holdMinutes(),
                'visitor_cap' => CapacitySchedule::visitorCap(),
                'cancellation_cutoff_days' => \App\Support\ResortPolicy::cancellationCutoffDays(),
                'tax' => [
                    'active' => $tax->chargesGuestVat(),
                    'rate' => (float) ($tax->vat_rate ?? 12),
                    'exclusive' => $tax->pricing_method === \App\Models\TaxConfiguration::METHOD_EXCLUSIVE,
                ],
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function exclusive(Request $request)
    {
        $units = $this->units();
        $checkIn = null;
        $checkOut = null;
        $nights = 0;
        $blocked = false;
        $dateMessage = 'Choose your dates on the booking page first.';

        try {
            if ($request->filled('check_in') && $request->filled('check_out')) {
                $in = Carbon::parse($request->query('check_in'))->startOfDay();
                $out = Carbon::parse($request->query('check_out'))->startOfDay();
                if ($in->lt(Carbon::today())) {
                    $dateMessage = 'Choose a check-in date that is today or later.';
                } elseif ($out->lte($in)) {
                    $dateMessage = 'Check-out has to be after check-in.';
                } else {
                    $checkIn = $in->toDateString();
                    $checkOut = $out->toDateString();
                    $nights = (int) $in->diffInDays($out);
                    $blocked = Booking::hasSpecialResortConflict($checkIn, $checkOut);
                    $dateMessage = null;
                }
            }
        } catch (\Throwable) {
            $dateMessage = 'Those dates could not be read. Go back and choose them again.';
        }

        $service = app(\App\Services\BookingService::class);
        $nightSum = $service->exclusiveNightlyRate();
        $user = $request->user();
        $visitorCap = CapacitySchedule::visitorCap();
        $plan = $checkIn ? $service->exclusiveActivityPlan($visitorCap, $checkIn) : collect();

        return view('public.exclusive', $this->shared('booking') + [
            'navSolid' => true,
            'units' => $units,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'nights' => $nights,
            'guests' => max(1, min($visitorCap, (int) $request->query('guests', old('guests_count', 2)))),
            'nightSum' => $nightSum,
            'total' => round($nightSum * $nights, 2),
            'capacity' => $visitorCap,
            'visitorCap' => $visitorCap,
            'exclusive' => Booking::exclusiveCopy(),
            'blocked' => $blocked,
            'dateMessage' => $dateMessage,
            'guestReady' => $user && method_exists($user, 'isTourist') && $user->isTourist(),
            'doneRef' => $request->query('done'),
            'doneBookings' => $this->doneBookings($request->query('done'), $user),
            'occasion' => (string) $request->query('occasion', old('occasion', '')),
            'includedActivities' => $plan->map(fn (array $row) => [
                'id' => $row['activity']->id,
                'title' => $row['activity']->title,
                'schedule' => $row['activity']->schedule ?: 'By arrangement',
                'price' => (float) ($row['activity']->price ?? 0),
                'cap' => $row['people'],
                'image' => $row['activity']->imageUrl(),
                'icon' => $row['activity']->icon ?: 'bi-water',
            ])->values(),
            'eventNote' => (string) $request->query('note', ''),
            'startStep' => $request->query('step') === 'pay' ? 'pay' : 'info',
        ]);
    }

    public function contact()
    {
        return view('public.contact', $this->shared('contact') + [
            'allUnits' => $this->units(),
        ]);
    }

    // ───────────────────────────────────────────────────────────────

    private function unitList(string $type)
    {
        $searchGuests = max(0, (int) request()->query('guests', 0));
        $units = AccommodationUnit::query()->where('unit_type', $type)
            ->when($searchGuests > 0, fn ($q) => $q->whereRaw('(max_occupancy + COALESCE(extra_guests_allowed, 0)) >= ?', [$searchGuests]))
            ->orderByDesc('is_available')
            ->orderBy('sort_order')
            ->orderBy('unit_number')
            ->get();

        $today = now()->toDateString();
        $availabilityMap = $units->mapWithKeys(function (AccommodationUnit $u) use ($today) {
            $ranges = Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($u->id));
            $occupiedToday = collect($ranges)->contains(fn ($r) => ($r['check_in'] ?? '') <= $today && $today < ($r['check_out'] ?? ''));

            return [$u->id => [
                'status' => $u->effectiveStatus($today),
                'status_label' => $u->is_available ? ($occupiedToday ? 'Unavailable' : 'Available') : $u->statusLabel($today),
                'status_reason' => $u->status_reason,
                'occupied_today' => $occupiedToday,
                'next_available' => $u->nextAvailableDate(),
                'booked_ranges' => array_slice($ranges, 0, 3),
            ]];
        });

        $availableCount = $units->filter(fn (AccommodationUnit $u) => $u->is_available && ! ($availabilityMap[$u->id]['occupied_today'] ?? false))->count();
        $bookableCount = $units->where('is_available', true)->count();

        $isRoom = $type === 'room';

        return view('public.units', $this->shared($isRoom ? 'rooms' : 'cottages') + [
            'units'           => $units,
            'availabilityMap' => $availabilityMap,
            'availableCount'  => $availableCount,
            'bookableCount'   => $bookableCount,
            'unitType'        => $type,
            'unitVariants'    => \App\Models\UnitVariant::forKind($type),
            'pageTitle'       => $isRoom ? 'Our Rooms' : 'Our Cottages',
            'pageLabel'       => $isRoom ? 'Time to reconnect' : 'By the water',
            'pageIntro'       => $isRoom
                ? 'Clean, quiet rooms a short walk from the sand. Every room lists its rate, live status, available dates, occupancy, and amenities.'
                : 'Open-air cottages for families and groups right on the beachfront. Check live availability, open dates, and rates.',
            'bannerImage'     => '/images/hero-landing.jpg',
        ]);
    }

    /** Values every public page needs: nav state, resort contact details, and the unit list for forms. */
    private function shared(string $navActive): array
    {
        $clock = function (?string $value, string $fallback): string {
            try {
                return Carbon::createFromFormat('H:i', (string) $value)->format('g:i A');
            } catch (\Throwable) {
                return $fallback;
            }
        };

        return [
            'navActive'  => $navActive,
            'resortInfo' => [
                'name'        => setting('resort_name', 'Talisay Beach Resort'),
                'email'       => setting('contact_email', 'info@talisayresort.com'),
                'phone'       => setting('contact_phone', ''),
                'hotline'     => ResortPolicy::hotline(),
                'address'     => setting('resort_address', 'Barangay Maslug, Baybay City, Leyte'),
                'opens'       => $clock(setting('opening_time', '06:00'), '6:00 AM'),
                'closes'      => $clock(setting('closing_time', '22:00'), '10:00 PM'),
                'late_refund' => (int) setting('late_cancellation_refund_percent', 50),
                'same_day'    => (int) setting('same_day_cancellation_refund', 0),
                'gcash_name'  => setting('gcash_name', 'Talisay Beach Resort'),
            ],
        ];
    }

    private function units()
    {
        return AccommodationUnit::available()->orderBy('sort_order')->orderBy('unit_number')->get();
    }

    private function publicReviews()
    {
        Review::sweepOpenComments();

        return Review::with(['user', 'booking.accommodationUnit'])->approved()->commentActive()
            ->whereNotNull('comment')->where('comment', '!=', '')
            ->orderByDesc('created_at');
    }

    private function averageRating(): float
    {
        return round((float) (Review::approved()->avg('rating') ?? 0), 1);
    }

    private function tourVideoUrl(?TourAsset $tourVideo): ?string
    {
        if ($tourVideo) {
            return $tourVideo->mediaUrl();
        }

        return file_exists(public_path('videos/virtual-tour.mp4')) ? '/videos/virtual-tour.mp4' : null;
    }

    /** A text setting, falling back to the default when the admin left it blank. */
    private function text(string $key, string $default): string
    {
        $value = trim((string) setting($key, ''));

        return $value !== '' ? $value : $default;
    }

    private function storageUrl(string $path): string
    {
        return '/storage/'.ltrim($path, '/');
    }

    /** Bookings shown on the confirmation / receipt panel after wizard submit. */
    private function doneBookings(mixed $done, $user)
    {
        $refs = collect(preg_split('/\s*,\s*/', (string) $done) ?: [])
            ->map(fn ($ref) => trim((string) $ref))
            ->filter()
            ->unique()
            ->values();

        if ($refs->isEmpty()) {
            return collect();
        }

        $query = Booking::query()
            ->with(['accommodationUnit', 'activities', 'payment'])
            ->whereIn('reference_no', $refs->all());

        if ($user) {
            $query->where('user_id', $user->id);
        }

        return $query->orderBy('id')->get();
    }
}
