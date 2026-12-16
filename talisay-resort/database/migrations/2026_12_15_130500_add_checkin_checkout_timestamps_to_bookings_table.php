<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'checked_in_at')) {
                $table->timestamp('checked_in_at')->nullable()->index()->after('checkin_status');
            }
            if (! Schema::hasColumn('bookings', 'checked_out_at')) {
                $table->timestamp('checked_out_at')->nullable()->index()->after('checked_in_at');
            }
            if (! Schema::hasColumn('bookings', 'checked_in_by')) {
                $table->unsignedBigInteger('checked_in_by')->nullable()->after('checked_out_at');
            }
            if (! Schema::hasColumn('bookings', 'checked_out_by')) {
                $table->unsignedBigInteger('checked_out_by')->nullable()->after('checked_in_by');
            }
        });

        // Backfill existing checked-in bookings
        DB::table('bookings')
            ->where('status', 'checked_in')
            ->whereNull('checked_in_at')
            ->update([
                'checked_in_at' => DB::raw('COALESCE(updated_at, created_at)'),
            ]);

        // Backfill existing checked-out / completed bookings
        DB::table('bookings')
            ->whereIn('status', ['checked_out', 'completed'])
            ->whereNull('checked_out_at')
            ->update([
                'checked_in_at' => DB::raw('COALESCE(checked_in_at, check_in_date, booking_date, created_at)'),
                'checked_out_at' => DB::raw('COALESCE(updated_at, created_at)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(
                ['checked_in_at', 'checked_out_at', 'checked_in_by', 'checked_out_by'],
                fn ($c) => Schema::hasColumn('bookings', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
