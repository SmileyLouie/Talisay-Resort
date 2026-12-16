<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'reschedule_count')) {
                $table->unsignedTinyInteger('reschedule_count')->default(0);
            }
            if (! Schema::hasColumn('bookings', 'policy_snapshot')) {
                $table->json('policy_snapshot')->nullable();
            }
            if (! Schema::hasColumn('bookings', 'late_checkout_fee')) {
                $table->decimal('late_checkout_fee', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('bookings', 'security_deposit_amount')) {
                $table->decimal('security_deposit_amount', 10, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(
                ['reschedule_count', 'policy_snapshot', 'late_checkout_fee', 'security_deposit_amount'],
                fn ($c) => Schema::hasColumn('bookings', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
