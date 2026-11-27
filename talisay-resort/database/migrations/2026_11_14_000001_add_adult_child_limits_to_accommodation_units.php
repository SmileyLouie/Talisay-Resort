<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accommodation_units', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_adults')->nullable();
            $table->unsignedSmallInteger('max_children')->default(0);
        });

        DB::table('accommodation_units')->update(['max_adults' => DB::raw('max_occupancy')]);
    }

    public function down(): void
    {
        Schema::table('accommodation_units', function (Blueprint $table) {
            $table->dropColumn(['max_adults', 'max_children']);
        });
    }
};
