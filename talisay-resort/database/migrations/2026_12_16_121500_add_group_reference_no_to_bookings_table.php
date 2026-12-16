<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'group_reference_no')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('group_reference_no', 40)->nullable()->after('reference_no')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bookings', 'group_reference_no')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropIndex(['group_reference_no']);
                $table->dropColumn('group_reference_no');
            });
        }
    }
};
