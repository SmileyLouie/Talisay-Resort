<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Lightweight change stamps so every screen can sync without waiting for WebSockets.
 * Pages poll these stamps and only re-fetch HTML when something actually changed.
 */
final class Realtime
{
    private const KEY = 'realtime.stamps';

    /** @return array{bookings:int,payments:int,notifications:int,capacity:int,tick:int} */
    public static function stamps(): array
    {
        $defaults = [
            'bookings' => 1,
            'payments' => 1,
            'notifications' => 1,
            'capacity' => 1,
            'tick' => 1,
        ];

        $stored = Cache::get(self::KEY, []);
        if (! is_array($stored)) {
            $stored = [];
        }

        return array_merge($defaults, array_intersect_key($stored, $defaults));
    }

    public static function bump(string ...$domains): void
    {
        $stamps = self::stamps();
        $stamps['tick'] = ($stamps['tick'] ?? 0) + 1;
        foreach ($domains as $domain) {
            if (array_key_exists($domain, $stamps)) {
                $stamps[$domain] = ($stamps[$domain] ?? 0) + 1;
            }
        }
        Cache::forever(self::KEY, $stamps);
    }

    public static function bumpBookings(): void
    {
        self::bump('bookings');
    }

    public static function bumpPayments(): void
    {
        self::bump('payments', 'bookings');
    }

    public static function bumpNotifications(): void
    {
        self::bump('notifications');
    }

    public static function bumpCapacity(): void
    {
        self::bump('capacity');
    }
}
