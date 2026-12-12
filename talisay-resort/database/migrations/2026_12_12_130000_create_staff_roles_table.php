<?php

use App\Models\StaffPermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_roles')) {
            Schema::create('staff_roles', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 100);
                $table->string('position', 100);
                $table->string('department', 100);
                $table->text('description')->nullable();
                $table->json('modules');
                $table->boolean('allow_multiple')->default(false);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // Seed built-in job presets if table is empty
        if (DB::table('staff_roles')->count() === 0) {
            $now = now();
            $order = 1;
            foreach (StaffPermission::PRESETS as $slug => $preset) {
                // Keep housekeeping inactive/hidden per resort policy
                $isHousekeeping = $slug === 'housekeeping';
                $modules = $preset['modules'] ?? [];
                if (! $isHousekeeping) {
                    unset($modules['housekeeping']);
                }

                DB::table('staff_roles')->insert([
                    'slug'           => $slug,
                    'name'           => $preset['name'],
                    'position'       => $preset['position'],
                    'department'     => $preset['department'],
                    'description'    => $preset['description'] ?? null,
                    'modules'        => json_encode($modules),
                    'allow_multiple' => ! empty($preset['allow_multiple']),
                    'is_active'      => ! $isHousekeeping,
                    'is_system'      => true,
                    'sort_order'     => $order++,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_roles');
    }
};
