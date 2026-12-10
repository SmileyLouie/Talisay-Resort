<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'discount_holder_name')) {
                $table->string('discount_holder_name', 120)->nullable()->after('discount_label');
            }
            if (! Schema::hasColumn('bookings', 'discount_id_number')) {
                $table->string('discount_id_number', 80)->nullable()->after('discount_holder_name');
            }
            if (! Schema::hasColumn('bookings', 'discount_proof_path')) {
                $table->string('discount_proof_path', 255)->nullable()->after('discount_id_number');
            }
            if (! Schema::hasColumn('bookings', 'discount_verification_status')) {
                $table->string('discount_verification_status', 20)->nullable()->after('discount_proof_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter(
                ['discount_holder_name', 'discount_id_number', 'discount_proof_path', 'discount_verification_status'],
                fn ($c) => Schema::hasColumn('bookings', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
