<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_discount_claims')) {
            return;
        }

        Schema::create('booking_discount_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->string('discount_name', 120);
            $table->string('discount_type', 20)->default('percent');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->string('discount_applies_to', 20)->default('all');
            $table->string('discount_scope', 40)->default('per_eligible_guest_share');
            $table->decimal('max_discount_amount', 10, 2)->nullable();
            $table->string('holder_name', 120);
            $table->string('id_number', 80);
            $table->string('proof_path', 255)->nullable();
            $table->decimal('computed_amount', 10, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_discount_claims');
    }
};
