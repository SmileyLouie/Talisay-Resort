<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discount_verification_types')) {
            Schema::create('discount_verification_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 100)->unique();
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (DB::table('discount_verification_types')->count() === 0) {
            $now = now();
            $defaults = [
                ['name' => 'Senior Citizen ID', 'slug' => 'senior_citizen_id', 'description' => 'OSCA / Senior Citizen Identification Card'],
                ['name' => 'PWD ID', 'slug' => 'pwd_id', 'description' => 'Person with Disability Identification Card'],
                ['name' => 'Student ID', 'slug' => 'student_id', 'description' => 'Valid School / University Student ID'],
                ['name' => 'Birth Certificate', 'slug' => 'birth_certificate', 'description' => 'PSA / Official Birth Certificate'],
                ['name' => 'Government-Issued ID', 'slug' => 'government_id', 'description' => 'National ID, Passport, Driver\'s License, or UMID'],
            ];
            foreach ($defaults as $idx => $item) {
                DB::table('discount_verification_types')->insert([
                    'name'        => $item['name'],
                    'slug'        => $item['slug'],
                    'description' => $item['description'],
                    'is_active'   => true,
                    'sort_order'  => $idx + 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }

        Schema::table('discounts', function (Blueprint $table) {
            if (! Schema::hasColumn('discounts', 'required_verification_ids')) {
                $table->json('required_verification_ids')->nullable()->after('requires_id');
            }
        });

        if (! Schema::hasTable('cancellation_policy_rules')) {
            Schema::create('cancellation_policy_rules', function (Blueprint $table) {
                $table->id();
                $table->string('label', 120);
                $table->unsignedInteger('min_days_before')->default(0);
                $table->unsignedInteger('max_days_before')->nullable(); // null = no upper bound (e.g. 3+ days)
                $table->unsignedTinyInteger('refund_percent')->default(0); // 0..100
                $table->string('applies_to', 20)->default('room'); // room | cottage | both
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (DB::table('cancellation_policy_rules')->count() === 0) {
            $now = now();
            $rules = [
                ['label' => '3+ days before arrival (Full refund)', 'min_days_before' => 3, 'max_days_before' => null, 'refund_percent' => 100, 'applies_to' => 'room', 'sort_order' => 1],
                ['label' => '2 days before arrival (50% refund)', 'min_days_before' => 2, 'max_days_before' => 2, 'refund_percent' => 50, 'applies_to' => 'room', 'sort_order' => 2],
                ['label' => '0–1 day before arrival (No refund)', 'min_days_before' => 0, 'max_days_before' => 1, 'refund_percent' => 0, 'applies_to' => 'room', 'sort_order' => 3],
            ];
            foreach ($rules as $rule) {
                DB::table('cancellation_policy_rules')->insert($rule + [
                    'is_active'  => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Seed default dynamic policy settings in system_settings if missing
        $policyDefaults = [
            'cancellation_policy_applies_to' => 'room',
            'cancellation_window_days'       => '3',
            'reschedule_enabled'             => '1',
            'reschedule_min_days_before'     => '3',
            'reschedule_applies_to'          => 'room',
        ];
        foreach ($policyDefaults as $key => $val) {
            if (! DB::table('system_settings')->where('key', $key)->exists()) {
                DB::table('system_settings')->insert([
                    'key'        => $key,
                    'value'      => $val,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_policy_rules');
        Schema::dropIfExists('discount_verification_types');
        if (Schema::hasColumn('discounts', 'required_verification_ids')) {
            Schema::table('discounts', fn (Blueprint $t) => $t->dropColumn('required_verification_ids'));
        }
    }
};
