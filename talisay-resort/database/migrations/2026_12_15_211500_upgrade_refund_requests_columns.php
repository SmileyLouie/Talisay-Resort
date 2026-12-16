<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('refund_requests')) {
            return;
        }

        Schema::table('refund_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('refund_requests', 'payment_id')) {
                $table->unsignedBigInteger('payment_id')->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'trigger_type')) {
                $table->string('trigger_type', 30)->default('cancellation');
            }
            if (! Schema::hasColumn('refund_requests', 'paid_amount')) {
                $table->decimal('paid_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('refund_requests', 'policy_percent')) {
                $table->unsignedTinyInteger('policy_percent')->default(0);
            }
            if (! Schema::hasColumn('refund_requests', 'processing_fee')) {
                $table->decimal('processing_fee', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('refund_requests', 'refund_amount')) {
                $table->decimal('refund_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('refund_requests', 'kept_amount')) {
                $table->decimal('kept_amount', 12, 2)->default(0);
            }
            if (! Schema::hasColumn('refund_requests', 'refund_method')) {
                $table->string('refund_method', 30)->default('gcash');
            }
            if (! Schema::hasColumn('refund_requests', 'recipient_name')) {
                $table->string('recipient_name', 120)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'recipient_account')) {
                $table->string('recipient_account', 120)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'is_force_majeure_override')) {
                $table->boolean('is_force_majeure_override')->default(false);
            }
            if (! Schema::hasColumn('refund_requests', 'reason')) {
                $table->string('reason', 500)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'admin_notes')) {
                $table->string('admin_notes', 500)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'payout_reference')) {
                $table->string('payout_reference', 120)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'payout_proof_path')) {
                $table->string('payout_proof_path', 255)->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'processed_by')) {
                $table->unsignedBigInteger('processed_by')->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
            if (! Schema::hasColumn('refund_requests', 'refunded_at')) {
                $table->timestamp('refunded_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Keep existing refund_requests columns intact on rollback
    }
};
