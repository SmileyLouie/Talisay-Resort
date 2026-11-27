<?php

namespace App\Support;

final class HousekeepingCatalog
{
    public const SERVICES = [
        'general_cleaning' => 'General Room Cleaning',
        'bathroom_cleaning' => 'Bathroom Cleaning',
        'change_sheets' => 'Change Bed Sheets',
        'replace_towels' => 'Replace Towels',
        'cleaning_supplies' => 'Request Cleaning Supplies',
        'trash_collection' => 'Trash Collection',
        'room_organization' => 'Room Organization',
        'additional_cleaning' => 'Additional Cleaning',
        'other' => 'Other Requests',
    ];

    public const PRIORITIES = [
        'low' => 'Low',
        'normal' => 'Normal',
        'high' => 'High',
        'urgent' => 'Urgent',
    ];

    public const REQUEST_STATUSES = [
        'pending' => 'Pending',
        'assigned' => 'Assigned',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const TASK_STATUSES = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'inspection_required' => 'Inspection Required',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'reassigned' => 'Reassigned',
    ];

    public static function serviceLabel(string $key): string
    {
        return self::SERVICES[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }
}
