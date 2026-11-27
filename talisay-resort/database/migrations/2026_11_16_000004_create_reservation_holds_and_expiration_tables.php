<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('hold_expires_at')->nullable()->after('cancelled_at');
            $table->timestamp('expiration_reminded_at')->nullable()->after('hold_expires_at');
            $table->timestamp('expiration_final_reminded_at')->nullable()->after('expiration_reminded_at');
        });

        Schema::table('booking_extensions', function (Blueprint $table) {
            $table->timestamp('hold_expires_at')->nullable()->after('approved_at');
            $table->timestamp('expiration_reminded_at')->nullable()->after('hold_expires_at');
            $table->timestamp('expiration_final_reminded_at')->nullable()->after('expiration_reminded_at');
        });

        if (Schema::hasTable('booking_schedule_requests')) {
            Schema::table('booking_schedule_requests', function (Blueprint $table) {
                $table->timestamp('hold_expires_at')->nullable()->after('approved_at');
                $table->timestamp('expiration_reminded_at')->nullable()->after('hold_expires_at');
                $table->timestamp('expiration_final_reminded_at')->nullable()->after('expiration_reminded_at');
            });
        }

        Schema::create('reservation_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('extension_id')->nullable()->constrained('booking_extensions')->nullOnDelete();
            $table->unsignedBigInteger('schedule_request_id')->nullable();
            $table->foreignId('accommodation_unit_id')->nullable()->constrained('accommodation_units')->nullOnDelete();
            $table->string('hold_type', 40); // booking_payment | extension_payment | extension_approval | schedule_payment
            $table->timestamp('hold_start');
            $table->timestamp('hold_expiration');
            $table->string('status', 20)->default('active'); // active | released | converted | expired
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'hold_expiration']);
            $table->index(['accommodation_unit_id', 'status']);
            $table->index('extension_id');
            $table->index('booking_id');
        });

        Schema::create('expiration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('extension_id')->nullable()->constrained('booking_extensions')->nullOnDelete();
            $table->foreignId('hold_id')->nullable()->constrained('reservation_holds')->nullOnDelete();
            $table->string('expiration_type', 40);
            $table->timestamp('expiration_deadline')->nullable();
            $table->string('expiration_status', 20)->default('expired');
            $table->timestamp('expired_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['expiration_type', 'expired_at']);
            $table->index('booking_id');
            $table->index('extension_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expiration_events');
        Schema::dropIfExists('reservation_holds');

        if (Schema::hasTable('booking_schedule_requests')) {
            Schema::table('booking_schedule_requests', function (Blueprint $table) {
                $table->dropColumn(['hold_expires_at', 'expiration_reminded_at', 'expiration_final_reminded_at']);
            });
        }

        Schema::table('booking_extensions', function (Blueprint $table) {
            $table->dropColumn(['hold_expires_at', 'expiration_reminded_at', 'expiration_final_reminded_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['hold_expires_at', 'expiration_reminded_at', 'expiration_final_reminded_at']);
        });
    }
};
