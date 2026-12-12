<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discounts')) {
            return;
        }
        Schema::table('discounts', function (Blueprint $table) {
            if (! Schema::hasColumn('discounts', 'max_bookings')) {
                $table->unsignedInteger('max_bookings')->nullable()->after('min_amount');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('discounts')) {
            return;
        }
        Schema::table('discounts', function (Blueprint $table) {
            if (Schema::hasColumn('discounts', 'max_bookings')) {
                $table->dropColumn('max_bookings');
            }
        });
    }
};
