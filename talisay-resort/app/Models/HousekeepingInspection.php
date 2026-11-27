<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HousekeepingInspection extends Model
{
    protected $fillable = [
        'housekeeping_task_id',
        'inspector_id',
        'result',
        'notes',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return ['inspected_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(HousekeepingTask::class, 'housekeeping_task_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }
}
