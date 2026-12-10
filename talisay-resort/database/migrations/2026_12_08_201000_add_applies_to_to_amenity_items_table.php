<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amenity_items') && ! Schema::hasColumn('amenity_items', 'applies_to')) {
            Schema::table('amenity_items', function (Blueprint $table) {
                $table->string('applies_to', 20)->default('both')->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('amenity_items') && Schema::hasColumn('amenity_items', 'applies_to')) {
            Schema::table('amenity_items', function (Blueprint $table) {
                $table->dropColumn('applies_to');
            });
        }
    }
};
