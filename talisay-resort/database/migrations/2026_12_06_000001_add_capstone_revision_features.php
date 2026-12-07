<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discounts')) {
            Schema::create('discounts', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('code', 40)->nullable()->unique();
                $table->string('type', 20)->default('percent'); // percent | fixed
                $table->decimal('value', 10, 2)->default(0);
                $table->string('applies_to', 30)->default('all'); // all | room | cottage | activity
                $table->decimal('min_amount', 10, 2)->default(0);
                $table->date('valid_from')->nullable();
                $table->date('valid_until')->nullable();
                $table->boolean('requires_id')->default(false);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('accommodation_units')) {
            Schema::table('accommodation_units', function (Blueprint $table) {
                if (! Schema::hasColumn('accommodation_units', 'status')) {
                    $table->string('status', 30)->default('available')->after('is_available');
                }
                if (! Schema::hasColumn('accommodation_units', 'status_reason')) {
                    $table->string('status_reason', 500)->nullable()->after('status');
                }
                if (! Schema::hasColumn('accommodation_units', 'status_updated_at')) {
                    $table->timestamp('status_updated_at')->nullable()->after('status_reason');
                }
                if (! Schema::hasColumn('accommodation_units', 'deleted_reason')) {
                    $table->string('deleted_reason', 500)->nullable()->after('status_updated_at');
                }
            });

            DB::table('accommodation_units')
                ->where('is_available', false)
                ->where('status', 'available')
                ->update(['status' => 'unavailable']);
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'discount_id')) {
                    $table->foreignId('discount_id')->nullable()->after('discount_amount')->constrained('discounts')->nullOnDelete();
                }
                if (! Schema::hasColumn('bookings', 'discount_label')) {
                    $table->string('discount_label', 150)->nullable()->after('discount_id');
                }
                if (! Schema::hasColumn('bookings', 'extra_hours')) {
                    $table->unsignedSmallInteger('extra_hours')->default(0)->after('hours_count');
                }
            });
        }

        if (Schema::hasTable('tax_configurations')) {
            Schema::table('tax_configurations', function (Blueprint $table) {
                if (! Schema::hasColumn('tax_configurations', 'change_summary')) {
                    $table->text('change_summary')->nullable()->after('notes');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tax_configurations') && Schema::hasColumn('tax_configurations', 'change_summary')) {
            Schema::table('tax_configurations', function (Blueprint $table) {
                $table->dropColumn('change_summary');
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (Schema::hasColumn('bookings', 'discount_id')) {
                    $table->dropConstrainedForeignId('discount_id');
                }
                if (Schema::hasColumn('bookings', 'discount_label')) {
                    $table->dropColumn('discount_label');
                }
                if (Schema::hasColumn('bookings', 'extra_hours')) {
                    $table->dropColumn('extra_hours');
                }
            });
        }

        if (Schema::hasTable('accommodation_units')) {
            Schema::table('accommodation_units', function (Blueprint $table) {
                $cols = array_filter(['status', 'status_reason', 'status_updated_at', 'deleted_reason'], fn ($c) => Schema::hasColumn('accommodation_units', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('discounts');
    }
};
