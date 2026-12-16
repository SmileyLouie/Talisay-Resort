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
                if (! Schema::hasColumn('discounts', 'discount_scope')) {
                    $table->string('discount_scope', 40)->default('entire_booking')->after('applies_to');
                }
                if (! Schema::hasColumn('discounts', 'max_units_per_id')) {
                    $table->unsignedTinyInteger('max_units_per_id')->default(1)->after('discount_scope');
                }
                if (! Schema::hasColumn('discounts', 'max_discount_amount')) {
                    $table->decimal('max_discount_amount', 10, 2)->nullable()->after('max_units_per_id');
                }
            });

            // Default existing ID-required discounts (Senior/PWD/Student) to 1 room/unit per verified ID
            DB::table('discounts')
                ->where('requires_id', true)
                ->where('discount_scope', 'entire_booking')
                ->update(['discount_scope' => 'per_id_single_unit']);
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'eligible_discount_guests')) {
                    $table->unsignedSmallInteger('eligible_discount_guests')->default(1)->after('discount_verification_status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('discounts')) {
            Schema::table('discounts', function (Blueprint $table) {
                $cols = array_filter(
                    ['discount_scope', 'max_units_per_id', 'max_discount_amount'],
                    fn ($col) => Schema::hasColumn('discounts', $col)
                );
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'eligible_discount_guests')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('eligible_discount_guests');
            });
        }
    }
};
