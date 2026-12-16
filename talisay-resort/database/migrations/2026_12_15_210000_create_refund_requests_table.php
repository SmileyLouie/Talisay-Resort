<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('refund_requests')) {
            return;
        }

        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger_type', 30)->default('cancellation'); // cancellation, downgrade, overpayment, force_majeure, manual
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->unsignedTinyInteger('policy_percent')->default(0);
            $table->decimal('processing_fee', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->decimal('kept_amount', 12, 2)->default(0);
            $table->string('refund_method', 30)->default('gcash'); // gcash, gotyme, bank, cash, resort_credit
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_account', 120)->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, refunded, rejected
            $table->boolean('is_force_majeure_override')->default(false);
            $table->string('reason', 500)->nullable();
            $table->string('admin_notes', 500)->nullable();
            $table->string('payout_reference', 120)->nullable();
            $table->string('payout_proof_path', 255)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_requests');
    }
};
