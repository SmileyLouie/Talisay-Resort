<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resort_activities', function (Blueprint $table) {
            $table->unsignedInteger('daily_limit')->nullable()->after('max_guests');
        });
    }

    public function down(): void
    {
        Schema::table('resort_activities', function (Blueprint $table) {
            $table->dropColumn('daily_limit');
        });
    }
};
