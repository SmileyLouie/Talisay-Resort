<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_guests')) {
            return;
        }

        Schema::create('booking_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedSmallInteger('guest_index')->default(1);
            $table->boolean('is_primary')->default(false);
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('guest_category', 24)->default('adult'); // adult | child | infant_free
            $table->foreignId('discount_id')->nullable()->constrained('discounts')->nullOnDelete();
            $table->foreignId('booking_discount_claim_id')->nullable()->constrained('booking_discount_claims')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'guest_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_guests');
    }
};
