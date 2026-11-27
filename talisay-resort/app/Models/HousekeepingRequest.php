<?php

namespace App\Models;

use App\Support\HousekeepingCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HousekeepingRequest extends Model
{
    protected $fillable = [
        'reference_no',
        'booking_id',
        'user_id',
        'accommodation_unit_id',
        'service_type',
        'priority',
        'status',
        'notes',
        'photo_paths',
        'assigned_to',
        'acknowledged_at',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'photo_paths' => 'array',
            'acknowledged_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function task(): HasOne
    {
        return $this->hasOne(HousekeepingTask::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(HousekeepingPhoto::class);
    }

    public function serviceLabel(): string
    {
        return HousekeepingCatalog::serviceLabel((string) $this->service_type);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled'], true);
    }
}
