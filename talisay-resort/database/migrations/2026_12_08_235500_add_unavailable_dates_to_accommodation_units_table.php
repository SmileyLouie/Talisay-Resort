<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accommodation_units')) {
            Schema::table('accommodation_units', function (Blueprint $table) {
                if (! Schema::hasColumn('accommodation_units', 'unavailable_from')) {
                    $table->date('unavailable_from')->nullable()->after('status_reason');
                }
                if (! Schema::hasColumn('accommodation_units', 'unavailable_until')) {
                    $table->date('unavailable_until')->nullable()->after('unavailable_from');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('accommodation_units')) {
            Schema::table('accommodation_units', function (Blueprint $table) {
                if (Schema::hasColumn('accommodation_units', 'unavailable_until')) {
                    $table->dropColumn('unavailable_until');
                }
                if (Schema::hasColumn('accommodation_units', 'unavailable_from')) {
                    $table->dropColumn('unavailable_from');
                }
            });
        }
    }
};
