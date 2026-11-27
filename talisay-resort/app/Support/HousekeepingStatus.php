<?php

namespace App\Support;

final class HousekeepingStatus
{
    public const CLEAN = 'clean';
    public const OCCUPIED = 'occupied';
    public const REQUESTED = 'requested';
    public const CLEANING = 'cleaning';
    public const INSPECTION = 'inspection';
    public const DIRTY = 'dirty';
    public const MAINTENANCE = 'maintenance';

    public const LABELS = [
        self::CLEAN => 'Clean and Ready',
        self::OCCUPIED => 'Occupied',
        self::REQUESTED => 'Housekeeping Requested',
        self::CLEANING => 'Cleaning in Progress',
        self::INSPECTION => 'Inspection Required',
        self::DIRTY => 'Needs Cleaning',
        self::MAINTENANCE => 'Maintenance Required',
    ];

    public const COLORS = [
        self::CLEAN => 'green',
        self::OCCUPIED => 'red',
        self::REQUESTED => 'orange',
        self::CLEANING => 'yellow',
        self::INSPECTION => 'blue',
        self::DIRTY => 'orange',
        self::MAINTENANCE => 'gray',
    ];

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function color(string $status): string
    {
        return self::COLORS[$status] ?? 'gray';
    }
}
