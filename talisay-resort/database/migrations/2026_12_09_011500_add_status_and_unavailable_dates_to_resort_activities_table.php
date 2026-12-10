<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resort_activities')) {
            Schema::table('resort_activities', function (Blueprint $table) {
                if (! Schema::hasColumn('resort_activities', 'status')) {
                    $table->string('status', 30)->default('available')->after('is_bookable');
                }
                if (! Schema::hasColumn('resort_activities', 'status_reason')) {
                    $table->text('status_reason')->nullable()->after('status');
                }
                if (! Schema::hasColumn('resort_activities', 'unavailable_from')) {
                    $table->date('unavailable_from')->nullable()->after('status_reason');
                }
                if (! Schema::hasColumn('resort_activities', 'unavailable_until')) {
                    $table->date('unavailable_until')->nullable()->after('unavailable_from');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('resort_activities')) {
            Schema::table('resort_activities', function (Blueprint $table) {
                foreach (['unavailable_until', 'unavailable_from', 'status_reason', 'status'] as $col) {
                    if (Schema::hasColumn('resort_activities', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
