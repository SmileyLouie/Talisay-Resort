<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

#[Fillable(['title', 'description', 'schedule', 'duration', 'meeting_point', 'included', 'what_to_bring', 'price', 'max_guests', 'daily_limit', 'icon', 'image_path', 'is_active', 'is_bookable', 'sort_order'])]

class ResortActivity extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_bookable' => 'boolean',
            'price'     => 'decimal:2',
            'max_guests' => 'integer',
            'daily_limit' => 'integer',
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

    public static function bookable(): \Illuminate\Support\Collection
    {
        if (! static::ready()) {
            return collect();
        }

        return static::active()->where('is_bookable', true)->get();
    }
}
