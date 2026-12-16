<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_change_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('plan_hash', 64);
            $table->json('selection');
            $table->timestamp('expires_at')->index();
            $table->string('idempotency_key', 100)->nullable();
            $table->foreignId('deposit_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'idempotency_key'], 'change_quote_booking_replay_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_change_quotes');
    }
};
