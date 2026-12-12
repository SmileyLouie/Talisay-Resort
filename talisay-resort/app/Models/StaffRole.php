<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StaffRole extends Model
{
    protected $table = 'staff_roles';

    protected $fillable = [
        'slug',
        'name',
        'position',
        'department',
        'description',
        'modules',
        'allow_multiple',
        'is_active',
        'is_system',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'modules'        => 'array',
            'allow_multiple' => 'boolean',
            'is_active'      => 'boolean',
            'is_system'      => 'boolean',
            'sort_order'     => 'integer',
        ];
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    /**
     * Build a unique slug from a job name.
     */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name, '_') ?: 'staff_role';
        $base = substr($base, 0, 65);
        $slug = $base;
        $i = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '_' . $i++;
        }

        return $slug;
    }

    /**
     * Convert this DB role row to the preset array shape used by Staff Role Management.
     */
    public function toPresetArray(): array
    {
        return [
            'id'             => $this->id,
            'slug'           => $this->slug,
            'name'           => $this->name,
            'department'     => $this->department,
            'position'       => $this->position,
            'description'    => (string) ($this->description ?? ''),
            'allow_multiple' => (bool) $this->allow_multiple,
            'is_active'      => (bool) $this->is_active,
            'is_system'      => (bool) $this->is_system,
            'modules'        => is_array($this->modules) ? $this->modules : [],
        ];
    }

    /**
     * Staff members currently holding this role's position title.
     */
    public function assignedStaffCount(): int
    {
        return User::query()
            ->where('role', 'staff')
            ->whereRaw('lower(trim(position)) = ?', [mb_strtolower(trim($this->position))])
            ->count();
    }
}
