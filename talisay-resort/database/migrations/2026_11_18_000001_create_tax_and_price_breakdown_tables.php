<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('tax_name', 120)->default('VAT');
            $table->string('registration_type', 20)->default('non_vat'); // vat|non_vat|other
            $table->decimal('vat_rate', 5, 2)->default(12.00);
            $table->string('pricing_method', 20)->default('inclusive'); // inclusive|exclusive
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->string('business_name', 180)->nullable();
            $table->string('business_address', 255)->nullable();
            $table->string('tin', 40)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('subtotal_amount', 12, 2)->nullable()->after('total_amount');
            $table->decimal('discount_amount', 12, 2)->nullable()->after('subtotal_amount');
            $table->decimal('taxable_amount', 12, 2)->nullable()->after('discount_amount');
            $table->decimal('tax_amount', 12, 2)->nullable()->after('taxable_amount');
            $table->string('tax_registration_type', 20)->nullable()->after('tax_amount');
            $table->string('tax_pricing_method', 20)->nullable()->after('tax_registration_type');
            $table->decimal('tax_rate_applied', 5, 2)->nullable()->after('tax_pricing_method');
            $table->json('price_breakdown')->nullable()->after('tax_rate_applied');
        });

        Schema::create('booking_price_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('source_type', 40)->default('booking'); // booking|extension|schedule
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('item_key', 80)->nullable();
            $table->string('item_category', 40); // accommodation|activity|fee|discount|tax|other
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('taxable_amount', 12, 2)->default(0);
            $table->string('tax_type', 40)->nullable(); // vat|none|exempt|zero_rated
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['booking_id', 'source_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_price_breakdowns');

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'subtotal_amount',
                'discount_amount',
                'taxable_amount',
                'tax_amount',
                'tax_registration_type',
                'tax_pricing_method',
                'tax_rate_applied',
                'price_breakdown',
            ]);
        });

        Schema::dropIfExists('tax_configurations');
    }
};
