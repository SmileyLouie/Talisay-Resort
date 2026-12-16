<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accommodation_units', function (Blueprint $table) {
            if (! Schema::hasColumn('accommodation_units', 'extra_guests_allowed')) {
                $table->unsignedTinyInteger('extra_guests_allowed')->default(0)->after('max_children');
            }
            if (! Schema::hasColumn('accommodation_units', 'extra_guest_max_age')) {
                $table->unsignedTinyInteger('extra_guest_max_age')->nullable()->after('extra_guests_allowed');
            }
            if (! Schema::hasColumn('accommodation_units', 'extra_guest_fee')) {
                $table->decimal('extra_guest_fee', 10, 2)->default(0)->after('extra_guest_max_age');
            }
        });
    }

    public function down(): void
    {
        Schema::table('accommodation_units', function (Blueprint $table) {
            foreach (['extra_guest_fee', 'extra_guest_max_age', 'extra_guests_allowed'] as $col) {
                if (Schema::hasColumn('accommodation_units', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
