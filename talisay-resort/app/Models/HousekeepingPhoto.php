<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class HousekeepingPhoto extends Model
{
    protected $fillable = [
        'housekeeping_task_id',
        'housekeeping_request_id',
        'uploaded_by',
        'kind',
        'path',
        'caption',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(HousekeepingTask::class, 'housekeeping_task_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(HousekeepingRequest::class, 'housekeeping_request_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return '/storage/'.ltrim((string) $this->path, '/');
    }
}
