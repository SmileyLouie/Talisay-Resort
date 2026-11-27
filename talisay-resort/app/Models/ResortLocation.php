<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResortLocation extends Model
{
    protected $fillable = [
        'code',
        'name',
        'location_type',
        'zone',
        'map_x',
        'map_y',
        'icon',
        'description',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
