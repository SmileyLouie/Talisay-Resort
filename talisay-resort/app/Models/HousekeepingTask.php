<?php

namespace App\Models;

use App\Support\HousekeepingCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HousekeepingTask extends Model
{
    protected $fillable = [
        'task_code',
        'housekeeping_request_id',
        'booking_id',
        'accommodation_unit_id',
        'assigned_to',
        'assigned_by',
        'category',
        'title',
        'description',
        'priority',
        'status',
        'due_at',
        'accepted_at',
        'started_at',
        'completed_at',
        'requires_inspection',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'requires_inspection' => 'boolean',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(HousekeepingRequest::class, 'housekeeping_request_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(HousekeepingTaskHistory::class)->latest();
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(HousekeepingInspection::class)->latest();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(HousekeepingPhoto::class);
    }

    public function categoryLabel(): string
    {
        return HousekeepingCatalog::serviceLabel((string) $this->category);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['approved', 'rejected'], true);
    }
}
