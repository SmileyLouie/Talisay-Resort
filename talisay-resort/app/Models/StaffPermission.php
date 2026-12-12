<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StaffPermission extends Model
{
    use HasFactory;

    protected $table = 'staff_permissions';

    protected $fillable = [
        'user_id',
        'module',
        'actions',
    ];

    protected $casts = [
        'actions' => 'array',
    ];

    /**
     * Assignable modules that map to real staff portal screens.
     */
    public const MODULES = [
        'bookings' => [
            'name'        => 'Bookings',
            'description' => 'Reservations, check-in/out, status updates, and the booking calendar.',
            'icon'        => 'bi-calendar-check-fill',
            'actions'     => ['view', 'create', 'edit', 'confirm', 'cancel', 'check_in_out', 'delete'],
            'default'     => ['view', 'create', 'edit', 'confirm', 'check_in_out'],
        ],
        'payments' => [
            'name'        => 'Payments',
            'description' => 'Payment records, GCash proof verification, approvals, and refunds.',
            'icon'        => 'bi-credit-card-fill',
            'actions'     => ['view', 'verify', 'update', 'refund'],
            'default'     => ['view', 'verify'],
        ],
        'accommodations' => [
            'name'        => 'Rooms & Cottages',
            'description' => 'Room and cottage units, pricing, amenities, and availability.',
            'icon'        => 'bi-building',
            'actions'     => ['view', 'create', 'edit', 'toggle_availability', 'delete'],
            'default'     => ['view', 'edit', 'toggle_availability'],
        ],
        'activities' => [
            'name'        => 'Activities',
            'description' => 'Resort activities list, schedules, pricing, and bookable options.',
            'icon'        => 'bi-water',
            'actions'     => ['view', 'manage'],
            'default'     => ['view', 'manage'],
        ],
        'reports' => [
            'name'        => 'Reports & Analytics',
            'description' => 'Operational summaries, occupancy figures, and PDF/Excel exports.',
            'icon'        => 'bi-bar-chart-fill',
            'actions'     => ['view', 'export'],
            'default'     => ['view', 'export'],
        ],
        'housekeeping' => [
            'name'        => 'Housekeeping',
            'description' => 'Guest cleaning requests, assigned tasks, resort map, and room readiness. Task assignment is managed in File Maintenance.',
            'icon'        => 'bi-broom',
            'actions'     => ['view', 'manage_tasks', 'inspect', 'view_reports'],
            'default'     => ['view', 'manage_tasks'],
        ],
    ];

    /**
     * Common role presets for one-click assignment.
     */
    public const PRESETS = [
        'front_desk' => [
            'name'        => 'Front Desk / Booking Staff',
            'department'  => 'Front Office',
            'position'    => 'Front Desk Officer',
            'description' => 'Bookings, rooms & cottages, and activities.',
            'modules'     => [
                'bookings'       => ['view', 'create', 'edit', 'confirm', 'check_in_out'],
                'accommodations' => ['view', 'toggle_availability'],
                'activities'     => ['view', 'manage'],
            ],
        ],
        'cashier' => [
            'name'        => 'Cashier / Payment Staff',
            'department'  => 'Finance & Billing',
            'position'    => 'Billing & Cashier Specialist',
            'description' => 'Payments and reports & analytics.',
            'modules'     => [
                'payments' => ['view', 'verify', 'update', 'refund'],
                'reports'  => ['view', 'export'],
            ],
        ],
        'operations_lead' => [
            'name'        => 'Resort Operations Supervisor',
            'department'  => 'Resort Operations',
            'position'    => 'Operations Supervisor',
            'description' => 'Broad access across bookings, rooms, activities, and reports.',
            'modules'     => [
                'bookings'       => ['view', 'create', 'edit', 'confirm', 'check_in_out'],
                'payments'       => ['view', 'verify'],
                'accommodations' => ['view', 'edit', 'toggle_availability'],
                'activities'     => ['view', 'manage'],
                'reports'        => ['view', 'export'],
                'housekeeping'   => ['view', 'inspect', 'view_reports'],
            ],
        ],
        'housekeeping' => [
            'name'           => 'Housekeeping Attendant',
            'department'     => 'Housekeeping',
            'position'       => 'Housekeeping Attendant',
            'description'    => 'Housekeeping tasks and resort map. Multiple attendants are allowed.',
            'allow_multiple' => true,
            'modules'        => [
                'housekeeping' => ['view', 'manage_tasks'],
            ],
        ],
    ];

    /**
     * Modules visible in UI (excludes hidden housekeeping).
     */
    public static function visibleModules(): array
    {
        return array_filter(
            self::MODULES,
            fn ($key) => $key !== 'housekeeping',
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Load job role presets dynamically from the staff_roles table (falling back to PRESETS).
     */
    public static function allPresets(bool $onlyActive = true): array
    {
        if (StaffRole::ready()) {
            $query = StaffRole::query()
                ->where('slug', '!=', 'housekeeping')
                ->orderByRaw('LOWER(name) ASC')
                ->orderBy('id');

            if ($onlyActive) {
                $query->where('is_active', true);
            }

            $rows = $query->get();
            if ($rows->isNotEmpty() || ! $onlyActive) {
                $out = [];
                foreach ($rows as $role) {
                    $out[$role->slug] = $role->toPresetArray();
                }

                return $out;
            }
        }

        return array_filter(
            self::PRESETS,
            fn ($key) => $key !== 'housekeeping',
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Permission belongs to a User.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
