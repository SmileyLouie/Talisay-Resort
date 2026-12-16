<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('original_unit_id')->nullable()->constrained('accommodation_units')->nullOnDelete();
            $table->foreignId('requested_unit_id')->nullable()->constrained('accommodation_units')->nullOnDelete();
            $table->date('original_check_out');
            $table->date('requested_check_out');
            $table->date('extension_start');
            $table->date('extension_end');
            $table->unsignedSmallInteger('additional_nights');
            $table->decimal('amount_due', 12, 2)->default(0);
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('status', 32)->default('requested');
            $table->string('payment_method', 40)->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
            $table->index(['status', 'extension_start', 'extension_end']);
            $table->index('requested_unit_id');
        });

        Schema::create('booking_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('accommodation_unit_id')->constrained('accommodation_units')->cascadeOnDelete();
            $table->foreignId('extension_id')->nullable()->constrained('booking_extensions')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('allocation_type', 20)->default('original');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['accommodation_unit_id', 'start_date', 'end_date'], 'booking_allocations_unit_dates_idx');
            $table->index(['booking_id', 'status']);
            $table->index('extension_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_allocations');
        Schema::dropIfExists('booking_extensions');
    }
};
