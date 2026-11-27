<?php

use App\Support\PracticeGcash;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_wallets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 11)->unique();
            $table->string('name');
            $table->string('pin_hash');
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('fund_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('counterparty')->nullable();
            $table->string('reference')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['payment_id', 'type']);
            $table->index('created_at');
        });

        $now = now();
        foreach (PracticeGcash::ACCOUNTS as [$number, $name, $pin]) {
            DB::table('practice_wallets')->insert([
                'number' => $number,
                'name' => $name,
                'pin_hash' => Hash::make($pin),
                'balance' => PracticeGcash::STARTING_BALANCE,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fund_transactions');
        Schema::dropIfExists('practice_wallets');
    }
};
