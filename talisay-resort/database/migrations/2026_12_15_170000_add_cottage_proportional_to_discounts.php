<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('discounts')) {
            Schema::table('discounts', function (Blueprint $table) {
                if (! Schema::hasColumn('discounts', 'cottage_proportional')) {
                    $table->boolean('cottage_proportional')->default(false)->after('max_discount_amount');
                }
            });

            // Default ID-required discounts (Senior/PWD/Student) to proportional guest-share on shared cottages
            DB::table('discounts')
                ->where('requires_id', true)
                ->update(['cottage_proportional' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('discounts') && Schema::hasColumn('discounts', 'cottage_proportional')) {
            Schema::table('discounts', function (Blueprint $table) {
                $table->dropColumn('cottage_proportional');
            });
        }
    }
};
