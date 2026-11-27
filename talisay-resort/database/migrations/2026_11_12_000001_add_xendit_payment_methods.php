<?php

use App\Models\PaymentMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        PaymentMethod::ensureGatewayMethods();
    }

    public function down(): void
    {
        DB::table('payment_methods')->whereIn('code', ['xendit', 'xendit_qrph'])->delete();
    }
};
