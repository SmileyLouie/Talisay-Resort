<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'payment_status')) {
                $table->string('payment_status', 30)->default('unpaid')->index()->after('status');
            }
            if (! Schema::hasColumn('bookings', 'checkin_status')) {
                $table->string('checkin_status', 30)->default('waiting')->index()->after('payment_status');
            }
        });

        // Backfill all existing bookings from live payment & stay states
        Booking::with('payment')->chunkById(100, function ($chunk) {
            foreach ($chunk as $booking) {
                $booking->syncDerivedStatuses(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(['payment_status', 'checkin_status'], fn ($c) => Schema::hasColumn('bookings', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
