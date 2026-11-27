<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HousekeepingSchedule extends Model
{
    protected $fillable = [
        'accommodation_unit_id',
        'assigned_to',
        'created_by',
        'schedule_date',
        'shift',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return ['schedule_date' => 'date'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
