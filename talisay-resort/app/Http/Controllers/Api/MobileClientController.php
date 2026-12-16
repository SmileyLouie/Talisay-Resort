<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\CapacitySchedule;
use App\Models\Discount;
use App\Models\GalleryPhoto;
use App\Models\PaymentMethod;
use App\Models\ResortActivity;
use App\Models\Review;
use App\Models\SystemSetting;
use App\Models\TourAsset;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Tax\TaxConfigurationService;
use App\Support\BookingRules;
use App\Support\PortalSites;
use App\Support\ResortPolicy;
use App\Support\SignupChecks;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MobileClientController extends Controller
{
    public function register(Request $request)
    {
        $split = $request->filled('first_name') || $request->filled('last_name');
        $data = $request->validate(SignupChecks::registrationRules($split));

        $user = User::create([
            'name' => $split ? SignupChecks::joinName($data['first_name'], $data['middle_name'] ?? null, $data['last_name']) : SignupChecks::joinName($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => SignupChecks::normalizePhone($data['phone']),
            'password' => Hash::make($data['password']),
            'role' => 'tourist',
            'is_active' => true,
            'account_status' => 'active',
        ]);

        return response()->json([
            'token' => $user->createToken('mobile')->plainTextToken,
            'user' => $user,
        ], 201);
    }

    /** Live check of one sign-up field while the guest types, on the website and in the app. */
    public function checkSignup(Request $request)
    {
        $data = $request->validate([
            'field' => ['required', 'in:' . implode(',', SignupChecks::CHECKED_FIELDS)],
            'value' => ['nullable', 'string', 'max:255'],
            'signup' => ['nullable', 'boolean'],
            'required' => ['nullable', 'boolean'],
            'who' => ['nullable', 'in:self,other'],
        ]);
        $message = SignupChecks::field(
            $data['field'],
            $data['value'] ?? '',
            $request->boolean('signup', true),
            $request->boolean('required', true),
            ($data['who'] ?? 'self') === 'other',
        );

        return response()->json(['ok' => $message === null, 'message' => $message]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($data['email']))])->first();

        if (!$user || !$user->isTourist() || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password. Please try again.'],
            ]);
        }

        if ($user->is_active === false || in_array($user->account_status, ['inactive', 'suspended'], true)) {
            throw ValidationException::withMessages([
                'email' => ['This guest account cannot sign in.'],
            ]);
        }

        return response()->json([
            'token' => $user->createToken('mobile')->plainTextToken,
            'user' => $user,
        ]);
    }

    /**
     * Housekeeping / staff mobile login (Sanctum).
     * Only active admin or staff with housekeeping access.
     */
    public function staffLogin(Request $request)
    {
        $data = $request->validate([
            'email' => ['nullable', 'string'],
            'login' => ['nullable', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = trim((string) ($data['login'] ?? $data['email'] ?? ''));
        if ($loginInput === '') {
            throw ValidationException::withMessages([
                'email' => ['Enter your email or staff ID.'],
            ]);
        }

        $user = User::query()
            ->where(function ($q) use ($loginInput) {
                $q->whereRaw('lower(email) = ?', [mb_strtolower($loginInput)])
                    ->orWhereRaw('upper(staff_id) = ?', [mb_strtoupper($loginInput)]);
            })
            ->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password. Please try again.'],
            ]);
        }

        if ($user->is_active === false || in_array($user->account_status, ['inactive', 'suspended'], true)) {
            throw ValidationException::withMessages([
                'email' => ['This staff account cannot sign in.'],
            ]);
        }

        if (!$user->isAdmin() && !($user->isStaff() && $user->hasPermission('housekeeping', 'view'))) {
            throw ValidationException::withMessages([
                'email' => ['This account does not have housekeeping mobile access.'],
            ]);
        }

        return response()->json([
            'token' => $user->createToken('staff-mobile')->plainTextToken,
            'user' => $user,
            'role' => $user->role,
            'modules' => $user->assignedModules(),
        ]);
    }

    public function paymentInfo()
    {
        return response()->json([
            'card_name' => SystemSetting::get('card_name', PaymentMethod::DEFAULT_CARD_NAME),
            'card_number' => SystemSetting::get('card_number', PaymentMethod::DEFAULT_CARD_NUMBER),
            'gcash_name' => SystemSetting::get('gcash_name', PaymentMethod::DEFAULT_GCASH_NAME),
            'gcash_number' => SystemSetting::get('gcash_number', PaymentMethod::DEFAULT_GCASH_NUMBER),
            'gotyme_name' => SystemSetting::get('gotyme_name', PaymentMethod::DEFAULT_GOTYME_NAME),
            'gotyme_number' => SystemSetting::get('gotyme_number', PaymentMethod::DEFAULT_GOTYME_NUMBER),
            'methods' => PaymentMethod::catalog()
                ->map(function ($method) {
                    $account = PaymentMethod::details($method);

                    return [
                        'code' => $method->code,
                        'name' => match ($method->code) {
                            'card' => 'Card',
                            'gcash' => 'GCash',
                            'gotyme' => 'GoTyme',
                            default => $method->name,
                        },
                        'kind' => $method->kind,
                        'hint' => match (true) {
                            $method->kind === 'cash' => 'Pay at the front desk',
                            $method->code === 'card' => 'Auto-pay to Admin Card',
                            $method->code === 'gcash' => 'Resort GCash account + receipt',
                            $method->code === 'gotyme' => 'Resort GoTyme account + receipt',
                            default => 'Send, then upload the receipt',
                        },
                        'account_name' => $account['name'],
                        'account_number' => $account['number'],
                        'instructions' => $account['instructions'],
                        'qr_url' => $method->qrUrl(),
                    ];
                })->values(),
            'gateway_ready' => PaymentMethod::gatewayConnected(),
            'guest_proof' => SystemSetting::get('xendit_guest_proof', '1') !== '0',
            'hold_minutes' => BookingRules::holdMinutes(),
            'cancellation_rules' => ResortPolicy::cancellationRules(),
            'opening_time' => BookingRules::openingTime(),
            'closing_time' => BookingRules::closingTime(),
            'hour_options' => collect(BookingRules::hourlyStartTimes())
                ->map(fn($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'activity_usage' => (object) ResortActivity::upcomingUsage(),
            'exclusive_busy' => Booking::publicCalendarRanges(Booking::exclusiveBlockedRanges()),
            'full_resort_days' => Booking::publicCalendarRanges(Booking::fullResortRanges()),
            'check_in_time' => BookingRules::checkInTime(),
            'check_out_time' => BookingRules::checkOutTime(),
            'min_booking_date' => now()->addDay()->format('Y-m-d'),
            'max_booking_date' => BookingRules::maxBookingDateString(),
            'discounts' => Discount::ready()
                ? Discount::query()
                    ->activeValid()
                    ->orderBy('name')
                    ->get()
                    ->map(fn(Discount $d) => [
                        'id' => $d->id,
                        'name' => $d->name,
                        'code' => $d->code,
                        'type' => $d->type,
                        'value' => (float) $d->value,
                        'summary' => $d->formattedValue() . ' off',
                        'requires_id_proof' => (bool) $d->requires_id,
                        'is_promo' => filled($d->code),
                        'min_amount' => $d->min_amount !== null ? (float) $d->min_amount : null,
                        'max_bookings' => $d->max_bookings,
                        'remaining_bookings' => $d->remainingBookings(),
                    ])
                    ->values()
                : [],
            'activities' => ResortActivity::bookable()->map(fn($activity) => [
                'id' => $activity->id,
                'title' => $activity->title,
                'description' => $activity->description,
                'schedule' => $activity->schedule,
                'duration' => $activity->duration,
                'meeting_point' => $activity->meeting_point,
                'included' => $activity->included,
                'what_to_bring' => $activity->what_to_bring,
                'max_guests' => $activity->max_guests,
                'daily_limit' => $activity->daily_limit,
                'price' => $activity->price,
                'is_bookable' => (bool) $activity->is_bookable,
                'image' => $this->absoluteUrl($activity->imageUrl()),
            ])->values(),
            'exclusive_nightly_rate' => app(BookingService::class)->exclusiveNightlyRate(),
            'down_payment_percent' => BookingRules::downPaymentEnabled() ? BookingRules::downPaymentPercent() : 0,
            'tax' => $this->taxPayload(),
            'hourly_stays_enabled' => BookingRules::hourlyStaysEnabled(),
            'min_nights' => BookingRules::minNights(),
            'exclusive_title' => ($exclusiveCopy = Booking::exclusiveCopy())['title'],
            'exclusive_description' => $exclusiveCopy['description'],
            'exclusive_information' => $exclusiveCopy['information'],
            'visitor_cap' => CapacitySchedule::visitorCap(),
            'occasions' => Booking::occasions(),
        ]);
    }

    /** The same public site content the website shows, for the phone app. */
    public function site()
    {
        $name = setting('resort_name', 'Talisay Beach Resort');
        $address = setting('resort_address', 'Barangay Maslug, Baybay City, Leyte');
        $clock = function (?string $value, string $fallback): string {
            try {
                return Carbon::createFromFormat('H:i', (string) $value)->format('g:i A');
            } catch (\Throwable) {
                return $fallback;
            }
        };
        $tourAssets = TourAsset::active()->get();
        $tourVideo = $tourAssets->first(fn($asset) => $asset->type === 'video');
        $videoPath = $tourVideo ? $tourVideo->mediaUrl() : (file_exists(public_path('videos/virtual-tour.mp4')) ? '/videos/virtual-tour.mp4' : null);
        $reviews = Review::with(['user', 'booking.accommodationUnit'])->approved()->commentActive()
            ->whereNotNull('comment')->where('comment', '!=', '')
            ->orderByDesc('created_at')
            ->take(20)
            ->get();

        $heroGallery = GalleryPhoto::gallery()->ordered()->get();
        $heroImages = $heroGallery
            ->map(fn(GalleryPhoto $photo) => $this->absoluteUrl($photo->imageUrl()))
            ->filter()
            ->unique()
            ->values();
        if ($heroImages->isEmpty()) {
            $heroImages = collect([$this->absoluteUrl('/images/hero-landing.jpg')]);
        }

        $stripGallery = GalleryPhoto::homeStrip()->ordered()->get();
        $aboutGallerySource = $stripGallery->isNotEmpty() ? $stripGallery : $heroGallery;

        $livePayNames = PaymentMethod::catalog()->pluck('name')->filter()->values();
        $livePayList = match ($livePayNames->count()) {
            0 => 'online payment',
            1 => $livePayNames->first(),
            2 => $livePayNames->get(0) . ' or ' . $livePayNames->get(1),
            default => $livePayNames->slice(0, -1)->implode(', ') . ', or ' . $livePayNames->last(),
        };
        $liveOpens = BookingRules::display(BookingRules::openingTime());
        $liveCloses = BookingRules::display(BookingRules::closingTime());
        $liveCheckIn = BookingRules::display(BookingRules::checkInTime());
        $liveCheckOut = BookingRules::display(BookingRules::checkOutTime());
        $liveHourlyStarts = array_values(BookingRules::hourlyStartTimes());
        $liveHourlyRange = count($liveHourlyStarts) >= 2
            ? $liveHourlyStarts[0] . ' to ' . end($liveHourlyStarts)
            : $liveOpens . ' to ' . $liveCloses;

        return response()->json([
            'hero' => [
                'eyebrow' => $name . ' · Baybay City, Leyte',
                'title' => 'Welcome to Talisay',
                'title_accent' => 'Beach Resort.',
                'lead' => 'Rooms and cottages by the beach, a 360° look at the grounds before you arrive, and booking by the night, by the hour, or exclusive full-resort with ' . $livePayList . '.',
                'images' => $heroImages,
            ],
            'resort' => [
                'name' => $name,
                'email' => setting('contact_email', 'info@talisayresort.com'),
                'phone' => setting('contact_phone', ''),
                'address' => $address,
                'opens' => $liveOpens,
                'closes' => $liveCloses,
                'check_in' => $liveCheckIn,
                'check_out' => $liveCheckOut,
                'hourly_enabled' => BookingRules::hourlyStaysEnabled(),
                'hourly_range' => $liveHourlyRange,
                'min_booking_date' => now()->addDay()->format('Y-m-d'),
                'max_booking_date' => BookingRules::maxBookingDateString(),
                'late_refund' => (int) setting('late_cancellation_refund_percent', 50),
                'same_day' => (int) setting('same_day_cancellation_refund', 0),
                'cancellation_cutoff_days' => ResortPolicy::cancellationCutoffDays(),
            ],
            'about' => [
                'story' => $this->siteText('about_story', $name . ' is a family beach resort in ' . $address . '. Guests stay overnight in a room or cottage, spend a few hours by the water, and take a 360° tour of the grounds before they arrive.'),
                'story_paragraphs' => [
                    $this->siteText('about_story', $name . ' is a family beach resort in ' . $address . '. Guests stay overnight in a room or cottage, spend a few hours by the water, and take a 360° tour of the grounds before they arrive.'),
                    'Named after the coastal talisay trees that naturally shade the shoreline of Baybay City, Leyte, ' . $name . ' began as a peaceful family seaside haven where locals and visiting travelers could gather by calm turquoise waters, listen to the gentle surf, and unwind beneath golden Leyte sunsets.',
                    'Today, the resort is designed for every kind of coastal getaway — from quiet overnight stays and flexible hourly rests in clean, breezy rooms to sunlit family gatherings in open-air beachfront cottages and exclusive full-resort reservations for reunions, birthdays, and private celebrations.',
                    'Powered by our Smart Tourism System, planning your trip is effortless from the very start. Walk through the grounds in our interactive 360° virtual tour, check real-time availability, add snorkeling, island hopping, crystal kayaking, or a sunset bonfire to your itinerary, and book online with transparent pricing, verified Senior Citizen, PWD, and Student discounts, and 24/7 AI concierge support.',
                ],
                'vision' => $this->siteText('about_vision', 'To be the most welcoming beach destination in Baybay City, where every guest finds rest, clean water, and a warm Leyteño welcome.'),
                'mission' => $this->siteText('about_mission', 'We are committed to safe, clean, and affordable stays by the sea, honest pricing by the night or by the hour, and a booking experience that is as simple on a phone as it is at the front desk.'),
            ],
            'tour_video_url' => $this->absoluteUrl($videoPath),
            'tour_scenes' => $tourAssets->count(),
            'gallery' => $aboutGallerySource->map(fn(GalleryPhoto $photo) => [
                'title' => $photo->title,
                'caption' => $photo->caption,
                'image' => $this->absoluteUrl($photo->imageUrl()),
            ])->values(),
            'strip_gallery' => $aboutGallerySource->map(fn(GalleryPhoto $photo) => [
                'title' => $photo->title,
                'caption' => $photo->caption,
                'image' => $this->absoluteUrl($photo->imageUrl()),
            ])->values(),
            'activities' => ResortActivity::catalog()->map(fn(ResortActivity $activity) => [
                'id' => $activity->id,
                'title' => $activity->title,
                'description' => $activity->description,
                'schedule' => $activity->schedule,
                'duration' => $activity->duration,
                'meeting_point' => $activity->meeting_point,
                'included' => $activity->included,
                'what_to_bring' => $activity->what_to_bring,
                'max_guests' => $activity->max_guests,
                'daily_limit' => $activity->daily_limit,
                'price' => $activity->price,
                'is_bookable' => (bool) $activity->is_bookable,
                'image' => $this->absoluteUrl($activity->imageUrl()),
            ])->values(),
            'reviews' => $reviews->map(function (Review $review) {
                $author = trim((string) ($review->user?->name ?? ''));
                $parts = $author !== '' ? preg_split('/\s+/', $author) : [];
                $shown = $author === '' ? 'Resort guest' : $parts[0] . (count($parts) > 1 ? ' ' . mb_substr(end($parts), 0, 1) . '.' : '');

                return [
                    'name' => $shown,
                    'rating' => (int) $review->rating,
                    'comment' => $review->comment,
                    'when' => $review->created_at?->format('m/d/Y'),
                    'unit' => $review->booking?->accommodationUnit?->unit_number,
                ];
            })->values(),
            'review_count' => Review::approved()->count(),
            'average_rating' => round((float) (Review::approved()->avg('rating') ?? 0), 1),
            'social_login' => [
                'google' => filled(config('services.google.client_id')),
                'facebook' => filled(config('services.facebook.client_id')),
            ],
            'policies' => [
                'cancellation' => ResortPolicy::cancellationSummary(),
                'payment' => 'Pay online via ' . $livePayList . ', ' . (BookingRules::downPaymentEnabled()
                    ? 'either in full or with a ' . BookingRules::downPaymentPercent() . '% downpayment and settle the remaining balance at the front desk upon check-in.'
                    : 'in full to confirm your reservation.'),
                'advance_booking' => 'Online reservations are open from tomorrow up to 1 year in advance. Standard check-in starts at ' . $liveCheckIn . ' and check-out is at ' . $liveCheckOut . '.',
                'down_payment_percent' => BookingRules::downPaymentEnabled() ? BookingRules::downPaymentPercent() : 0,
            ],
            'links' => [
                'forgot_password' => PortalSites::clientUrl(route('password.request', [], false)),
                'terms' => PortalSites::clientUrl(route('public.terms', [], false)),
                'website' => PortalSites::clientUrl('/'),
            ],
        ]);
    }

    public function units()
    {
        $units = AccommodationUnit::orderBy('unit_type')->orderBy('sort_order')->orderBy('unit_number')->get()
            ->map(fn(AccommodationUnit $unit) => [
                'id' => $unit->id,
                'unit_number' => $unit->unit_number,
                'unit_type' => $unit->unit_type,
                'variant' => $unit->variant,
                'max_occupancy' => $unit->max_occupancy,
                'max_adults' => $unit->adultLimit(),
                'max_children' => $unit->childLimit(),
                'price_per_night' => $unit->price_per_night,
                'allows_hourly' => $unit->allowsHourly(),
                'hourly_rate' => $unit->allowsHourly() ? $unit->hourlyRate() : null,
                'description' => $unit->description,
                'amenities' => $unit->amenities ?? [],
                'floor_area_sqm' => $unit->floor_area_sqm,
                'bed_configuration' => $unit->bed_configuration,
                'is_available' => (bool) $unit->is_available,
                'status' => $unit->status ?: ($unit->is_available ? 'available' : 'unavailable'),
                'status_label' => match ($unit->status ?: ($unit->is_available ? 'available' : 'unavailable')) {
                    'under_maintenance' => 'Under Maintenance',
                    'unavailable' => 'Unavailable',
                    default => 'Available',
                },
                'images' => collect($unit->images ?? [])->map(fn($path) => url('storage/' . $path))->values(),
                'tour_video_url' => $unit->tour_video_path ? url('storage/' . $unit->tour_video_path) : null,
                'ranges' => Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($unit->id)),
            ]);

        return response()->json(['units' => $units]);
    }

    public function stay(Request $request, AccommodationUnit $unit)
    {
        $maxDate = BookingRules::maxBookingDateString();
        $data = $request->validate([
            'check_in' => ['required', 'date', 'after:today', "before_or_equal:{$maxDate}"],
            'check_out' => ['required_unless:stay_type,hour', 'nullable', 'date', 'after:check_in', "before_or_equal:{$maxDate}"],
            'stay_type' => ['nullable', 'in:night,hour'],
            'hours_count' => ['required_if:stay_type,hour', 'nullable', 'integer', 'min:1', 'max:12'],
            'hour_start' => ['required_if:stay_type,hour', 'nullable', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
        ], [
            'check_in.after' => 'Online reservations must be booked at least 1 day in advance. The earliest available check-in date is tomorrow (' . now()->addDay()->format('m/d/Y') . ').',
            'check_in.before_or_equal' => 'Reservations can only be booked up to 1 year in advance (latest date: ' . BookingRules::maxBookingDateDisplay() . ').',
            'check_out.before_or_equal' => 'Check-out cannot be more than 1 year from today (latest date: ' . BookingRules::maxBookingDateDisplay() . ').',
        ]);

        $hourly = ($data['stay_type'] ?? 'night') === 'hour';

        if ($hourly && !$unit->allowsHourly()) {
            return response()->json(['message' => 'Cottages are booked by the day only. Choose a day stay, or pick a room for an hourly stay.', 'errors' => ['stay_type' => ['Cottages are booked by the day only.']]], 422);
        }

        $hours = $hourly ? (int) $data['hours_count'] : null;
        $hourStart = $hourly ? (string) $data['hour_start'] : null;
        $passed = false;

        if ($hourly) {
            $startAt = Carbon::parse(Carbon::parse($data['check_in'])->format('Y-m-d') . ' ' . $hourStart);
            $passed = $startAt->lt(now());
            $endAt = $startAt->copy()->addHours($hours);
            $exclusive = $endAt->copy()->startOfDay();
            if ($endAt->gt($exclusive)) {
                $exclusive->addDay();
            }
            $checkIn = $startAt->format('Y-m-d');
            $checkOut = $exclusive->format('Y-m-d');
            $nights = 0;
            $conflict = $passed ? null : Booking::getConflictingBooking($unit->id, $checkIn, $checkOut, null, $hourStart, $hours);
        } else {
            [$checkIn, $checkOut, $nights] = Booking::normaliseStay($data['check_in'], $data['check_out']);
            $conflict = Booking::getConflictingBooking($unit->id, $checkIn, $checkOut);
        }

        $open = (bool) $unit->is_available && $conflict === null && !$passed;
        $breakdown = app(BookingService::class)->quoteStay(
            $unit,
            $hourly,
            (int) ($hours ?? 0),
            (int) $nights,
            [],
            [],
            ['payment_method' => 'gcash', 'payment_plan' => 'full']
        );

        $booked = collect(Booking::publicCalendarRanges(Booking::getBookedDateRangesForUnit($unit->id)))
            ->map(fn(array $range) => [
                'check_in' => $range['check_in'],
                'check_out' => $range['check_out'],
            ])
            ->values();

        return response()->json([
            'available' => $open,
            'nights' => $nights,
            'hours' => $hours,
            'price_per_night' => (float) $unit->price_per_night,
            'price_per_hour' => $unit->allowsHourly() ? $unit->hourlyRate() : null,
            'total_amount' => $breakdown->grandTotal,
            'price_breakdown' => $breakdown->toArray(),
            'tax_note' => $breakdown->taxNote,
            'message' => $open
                ? ($hourly ? 'That time is open.' : 'These dates are open.')
                : ($passed
                    ? 'Choose a start time that has not already passed.'
                    : ($unit->is_available
                        ? ($hourly ? $unit->unit_number . ' is already booked for that time.' : $unit->unit_number . ' is already booked on these dates.')
                        : 'This stay is not open for booking.')),
            'booked' => $booked,
        ]);
    }

    private function taxPayload(): array
    {
        $tax = app(TaxConfigurationService::class)->current();

        return [
            'registration_type' => $tax->registration_type,
            'registration_label' => $tax->registrationLabel(),
            'pricing_method' => $tax->pricing_method,
            'vat_rate' => (float) $tax->vat_rate,
            'charges_guest_vat' => $tax->chargesGuestVat(),
            'tax_name' => $tax->tax_name,
            'business_name' => $tax->business_name,
            'tin' => $tax->tin,
        ];
    }

    private function siteText(string $key, string $default): string
    {
        $value = trim((string) setting($key, ''));

        return $value !== '' ? $value : $default;
    }

    private function absoluteUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url(ltrim($path, '/'));
    }
}
