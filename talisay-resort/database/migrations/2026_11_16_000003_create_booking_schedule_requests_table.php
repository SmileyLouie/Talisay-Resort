<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_schedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accommodation_unit_id')->nullable()->constrained('accommodation_units')->nullOnDelete();
            $table->string('request_type', 32); // early_check_in | late_check_out
            $table->dateTime('original_at');
            $table->dateTime('requested_at');
            $table->dateTime('suggested_at')->nullable();
            $table->decimal('additional_hours', 8, 2)->default(0);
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
            $table->index(['request_type', 'status']);
            $table->index(['accommodation_unit_id', 'requested_at'], 'schedule_requests_unit_requested_idx');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('effective_check_in_time', 5)->nullable()->after('time_slot');
            $table->string('effective_check_out_time', 5)->nullable()->after('effective_check_in_time');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['effective_check_in_time', 'effective_check_out_time']);
        });
        Schema::dropIfExists('booking_schedule_requests');
    }
};
