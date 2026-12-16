<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

#[Fillable(['title', 'description', 'schedule', 'duration', 'meeting_point', 'included', 'what_to_bring', 'price', 'max_guests', 'daily_limit', 'icon', 'image_path', 'is_active', 'is_bookable', 'status', 'status_reason', 'unavailable_from', 'unavailable_until', 'sort_order'])]

class ResortActivity extends Model
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_UNDER_MAINTENANCE = 'under_maintenance';
    public const STATUS_UNAVAILABLE = 'unavailable';

    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_UNDER_MAINTENANCE,
        self::STATUS_UNAVAILABLE,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_bookable' => 'boolean',
            'price'     => 'decimal:2',
            'max_guests' => 'integer',
            'daily_limit' => 'integer',
            'unavailable_from' => 'date',
            'unavailable_until' => 'date',
        ];
    }

    /**
     * People already signed up per activity on one day (the booking's check-in date).
     *
     * @return array<int, int> activity id => people
     */
    public static function peopleBookedOn(string $date, ?int $exceptBookingId = null): array
    {
        return static::usageQuery()
            ->whereDate('bookings.check_in_date', $date)
            ->when($exceptBookingId, fn ($query) => $query->where('bookings.id', '!=', $exceptBookingId))
            ->groupBy('booking_activities.resort_activity_id')
            ->selectRaw('booking_activities.resort_activity_id as activity_id, SUM(booking_activities.quantity) as people')
            ->pluck('people', 'activity_id')
            ->map(fn ($people) => (int) $people)
            ->all();
    }

    /**
     * Upcoming days that already have sign-ups, for activities with a daily limit.
     *
     * @return array<int, array<string, int>> activity id => [Y-m-d => people]
     */
    public static function upcomingUsage(): array
    {
        $limited = static::query()->whereNotNull('daily_limit')->pluck('id');
        if ($limited->isEmpty()) {
            return [];
        }

        $usage = [];
        static::usageQuery()
            ->whereIn('booking_activities.resort_activity_id', $limited)
            ->whereDate('bookings.check_in_date', '>=', now()->toDateString())
            ->groupBy('booking_activities.resort_activity_id', 'day')
            ->selectRaw('booking_activities.resort_activity_id as activity_id, date(bookings.check_in_date) as day, SUM(booking_activities.quantity) as people')
            ->get()
            ->each(function ($row) use (&$usage) {
                $usage[(int) $row->activity_id][(string) $row->day] = (int) $row->people;
            });

        return $usage;
    }

    public function spotsLeftOn(string $date, ?int $exceptBookingId = null): ?int
    {
        if (! $this->daily_limit) {
            return null;
        }

        return max(0, $this->daily_limit - (static::peopleBookedOn($date, $exceptBookingId)[$this->id] ?? 0));
    }

    private static function usageQuery(): \Illuminate\Database\Query\Builder
    {
        return \Illuminate\Support\Facades\DB::table('booking_activities')
            ->join('bookings', 'bookings.id', '=', 'booking_activities.booking_id')
            ->whereNull('bookings.deleted_at')
            ->whereIn('bookings.status', Booking::ACTIVE_STATUSES);
    }

    public static function icons(): array
    {
        return [
            'bi-water' => 'Water',
            'bi-sun' => 'Sun',
            'bi-life-preserver' => 'Boat',
            'bi-bicycle' => 'Ride',
            'bi-camera' => 'Photo',
            'bi-people' => 'Group',
            'bi-tree' => 'Nature',
            'bi-cup-hot' => 'Food',
        ];
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? '/storage/'.ltrim($this->image_path, '/') : null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('title');
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    public static function catalog(): \Illuminate\Support\Collection
    {
        return static::ready() ? static::active()->get() : collect();
    }

    public function hasScheduledUnavailability(): bool
    {
        return in_array($this->status, [self::STATUS_UNDER_MAINTENANCE, self::STATUS_UNAVAILABLE], true)
            && $this->unavailable_from !== null;
    }

    public function unavailableUntilDate(): ?\Carbon\Carbon
    {
        if (! $this->unavailable_from) {
            return null;
        }

        return ($this->unavailable_until ?? $this->unavailable_from)->copy()->startOfDay();
    }

    public function unavailableDateRangeLabel(): ?string
    {
        if (! $this->hasScheduledUnavailability()) {
            return null;
        }
        $from = $this->unavailable_from->format('m/d/Y');
        $until = $this->unavailableUntilDate()->format('m/d/Y');

        return $from === $until ? $from : "{$from} – {$until}";
    }

    public function isBlockedOnDate(string $date): bool
    {
        if (! $this->hasScheduledUnavailability()) {
            return false;
        }
        $d = \Carbon\Carbon::parse($date)->startOfDay();

        return $d->betweenIncluded($this->unavailable_from->copy()->startOfDay(), $this->unavailableUntilDate());
    }

    /**
     * True when this activity has reached its maximum guests or daily bookings limit on a given date.
     */
    public function isAtCapacityOn(?string $date = null): bool
    {
        $day = $date ? \Carbon\Carbon::parse($date)->toDateString() : now()->toDateString();
        if (! $this->daily_limit && ! $this->max_guests) {
            return false;
        }

        $stats = static::usageQuery()
            ->where('booking_activities.resort_activity_id', $this->id)
            ->whereDate('bookings.check_in_date', $day)
            ->selectRaw('COUNT(DISTINCT booking_activities.booking_id) as booking_count, COALESCE(SUM(booking_activities.quantity), 0) as people_count')
            ->first();

        $people = (int) ($stats->people_count ?? 0);
        $bookingsCount = (int) ($stats->booking_count ?? 0);

        if ($this->daily_limit && ($people >= $this->daily_limit || $bookingsCount >= $this->daily_limit)) {
            return true;
        }
        if ($this->max_guests && $people >= $this->max_guests) {
            return true;
        }

        return false;
    }

    public function effectiveStatus(?string $date = null): string
    {
        $day = $date ? \Carbon\Carbon::parse($date)->startOfDay() : now()->startOfDay();

        if (! $this->is_active) {
            return in_array($this->status, [self::STATUS_UNDER_MAINTENANCE, self::STATUS_UNAVAILABLE], true)
                ? $this->status
                : self::STATUS_UNAVAILABLE;
        }
        if ($this->hasScheduledUnavailability()) {
            if ($day->betweenIncluded($this->unavailable_from->copy()->startOfDay(), $this->unavailableUntilDate())) {
                return (string) $this->status;
            }
        }
        if ($this->isAtCapacityOn($day->toDateString())) {
            return self::STATUS_UNAVAILABLE;
        }

        return self::STATUS_AVAILABLE;
    }

    public function statusLabel(?string $date = null): string
    {
        $day = $date ? \Carbon\Carbon::parse($date)->startOfDay() : now()->startOfDay();

        if (! $this->is_active) {
            return match ($this->effectiveStatus($day->toDateString())) {
                self::STATUS_UNDER_MAINTENANCE => 'Under Maintenance',
                self::STATUS_UNAVAILABLE => 'Unavailable',
                default => 'Available',
            };
        }
        if ($this->hasScheduledUnavailability()) {
            if ($day->betweenIncluded($this->unavailable_from->copy()->startOfDay(), $this->unavailableUntilDate())) {
                return $this->status === self::STATUS_UNDER_MAINTENANCE ? 'Under Maintenance' : 'Unavailable';
            }
            if ($this->isAtCapacityOn($day->toDateString())) {
                return 'Unavailable';
            }

            return $this->status === self::STATUS_UNDER_MAINTENANCE ? 'Scheduled Maintenance' : 'Scheduled Unavailable';
        }
        if ($this->isAtCapacityOn($day->toDateString())) {
            return 'Unavailable';
        }

        return 'Available';
    }

    public function hasActiveOrUpcomingBookings(): bool
    {
        $today = now()->toDateString();

        return BookingActivity::query()
            ->where('resort_activity_id', $this->id)
            ->whereHas('booking', function ($q) use ($today) {
                $q->whereIn('status', Booking::ACTIVE_STATUSES)
                    ->where(function ($inner) use ($today) {
                        $inner->whereDate('check_out_date', '>=', $today)
                            ->orWhere(function ($q2) use ($today) {
                                $q2->whereNull('check_out_date')->whereDate('booking_date', '>=', $today);
                            });
                    });
            })
            ->exists();
    }

    public static function bookable(): \Illuminate\Support\Collection
    {
        if (! static::ready()) {
            return collect();
        }

        return static::active()->where('is_bookable', true)->get();
    }
}
