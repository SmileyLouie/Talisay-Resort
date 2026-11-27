<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_configurations', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('tax_name');
            $table->json('taxable_items')->nullable()->after('notes');
            $table->json('exempt_items')->nullable()->after('taxable_items');
            $table->json('zero_rated_items')->nullable()->after('exempt_items');
        });

        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 40)->unique();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->string('customer_name');
            $table->string('original_transaction_id')->nullable();
            $table->string('original_payment_method', 40)->nullable();
            $table->decimal('original_amount_paid', 12, 2)->default(0);
            $table->decimal('requested_amount', 12, 2);
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('pending_review');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'requested_at']);
            $table->index('booking_id');
        });

        Schema::create('expense_records', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 40)->unique();
            $table->string('category', 80);
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 40)->nullable();
            $table->date('expense_date');
            $table->string('status', 20)->default('paid'); // pending|paid
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vendor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['expense_date', 'status']);
            $table->index('category');
        });

        Schema::create('cash_flow_entries', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 40)->unique();
            $table->date('entry_date');
            $table->string('direction', 10); // inflow|outflow
            $table->string('category', 80);
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 40)->nullable();
            $table->string('source_type', 40)->nullable(); // payment|expense|refund|manual|other_income
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['entry_date', 'direction']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_flow_entries');
        Schema::dropIfExists('expense_records');
        Schema::dropIfExists('refund_requests');

        Schema::table('tax_configurations', function (Blueprint $table) {
            $table->dropColumn(['description', 'taxable_items', 'exempt_items', 'zero_rated_items']);
        });
    }
};
