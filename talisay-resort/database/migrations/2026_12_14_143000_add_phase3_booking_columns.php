<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'rejection_reason_code')) {
                $table->string('rejection_reason_code', 60)->nullable()->after('cancellation_reason');
            }
            if (! Schema::hasColumn('bookings', 'rejection_reason_notes')) {
                $table->text('rejection_reason_notes')->nullable()->after('rejection_reason_code');
            }
            if (! Schema::hasColumn('bookings', 'upgrade_balance_notified_at')) {
                $table->timestamp('upgrade_balance_notified_at')->nullable()->after('no_show_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(
                ['rejection_reason_code', 'rejection_reason_notes', 'upgrade_balance_notified_at'],
                fn ($c) => Schema::hasColumn('bookings', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
