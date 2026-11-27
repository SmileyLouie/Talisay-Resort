<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accommodation_units', function (Blueprint $table) {
            if (! Schema::hasColumn('accommodation_units', 'housekeeping_status')) {
                $table->string('housekeeping_status', 32)->default('clean')->after('is_available');
            }
            if (! Schema::hasColumn('accommodation_units', 'map_x')) {
                $table->unsignedSmallInteger('map_x')->nullable()->after('sort_order');
            }
            if (! Schema::hasColumn('accommodation_units', 'map_y')) {
                $table->unsignedSmallInteger('map_y')->nullable()->after('map_x');
            }
            if (! Schema::hasColumn('accommodation_units', 'map_zone')) {
                $table->string('map_zone', 40)->nullable()->after('map_y');
            }
        });

        Schema::create('resort_locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('location_type', 40); // facility|amenity|service
            $table->string('zone', 40)->nullable();
            $table->unsignedSmallInteger('map_x')->default(50);
            $table->unsignedSmallInteger('map_y')->default(50);
            $table->string('icon', 40)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('housekeeping_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 32)->unique();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('accommodation_unit_id')->constrained('accommodation_units')->cascadeOnDelete();
            $table->string('service_type', 60);
            $table->string('priority', 20)->default('normal'); // low|normal|high|urgent
            $table->string('status', 30)->default('pending');
            $table->text('notes')->nullable();
            $table->json('photo_paths')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['accommodation_unit_id', 'status']);
        });

        Schema::create('housekeeping_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_code', 32)->unique();
            $table->foreignId('housekeeping_request_id')->nullable()->constrained('housekeeping_requests')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('accommodation_unit_id')->constrained('accommodation_units')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 60)->default('general_cleaning');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority', 20)->default('normal');
            $table->string('status', 30)->default('pending');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('requires_inspection')->default(true);
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['assigned_to', 'status']);
            $table->index(['accommodation_unit_id', 'status']);
        });

        Schema::create('housekeeping_task_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_task_id')->constrained('housekeeping_tasks')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('event', 60);
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('housekeeping_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_task_id')->constrained('housekeeping_tasks')->cascadeOnDelete();
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result', 20); // approved|rejected
            $table->text('notes')->nullable();
            $table->timestamp('inspected_at');
            $table->timestamps();
        });

        Schema::create('housekeeping_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_task_id')->nullable()->constrained('housekeeping_tasks')->cascadeOnDelete();
            $table->foreignId('housekeeping_request_id')->nullable()->constrained('housekeeping_requests')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->default('after'); // before|after|request|inspection
            $table->string('path');
            $table->string('caption')->nullable();
            $table->timestamps();
        });

        Schema::create('housekeeping_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_unit_id')->constrained('accommodation_units')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('schedule_date');
            $table->string('shift', 20)->default('morning');
            $table->string('status', 20)->default('planned');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['accommodation_unit_id', 'schedule_date', 'shift'], 'hk_schedule_unit_date_shift');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housekeeping_schedules');
        Schema::dropIfExists('housekeeping_photos');
        Schema::dropIfExists('housekeeping_inspections');
        Schema::dropIfExists('housekeeping_task_history');
        Schema::dropIfExists('housekeeping_tasks');
        Schema::dropIfExists('housekeeping_requests');
        Schema::dropIfExists('resort_locations');

        Schema::table('accommodation_units', function (Blueprint $table) {
            foreach (['housekeeping_status', 'map_x', 'map_y', 'map_zone'] as $col) {
                if (Schema::hasColumn('accommodation_units', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
