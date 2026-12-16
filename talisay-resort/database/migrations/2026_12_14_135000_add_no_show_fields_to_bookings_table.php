<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'no_show_at')) {
                $table->timestamp('no_show_at')->nullable()->after('cancelled_at');
            }
            if (! Schema::hasColumn('bookings', 'no_show_reason')) {
                $table->string('no_show_reason')->nullable()->after('no_show_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(['no_show_at', 'no_show_reason'], fn ($c) => Schema::hasColumn('bookings', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
