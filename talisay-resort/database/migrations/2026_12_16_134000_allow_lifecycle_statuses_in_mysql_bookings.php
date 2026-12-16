<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ORIGINAL_STATUSES = ['pending', 'paid', 'checked_in', 'checked_out', 'cancelled', 'completed'];

    private const LIFECYCLE_STATUSES = ['expired', 'no_show'];

    public function up(): void
    {
        if ($this->usesMysqlEnum()) {
            $this->changeStatuses([...self::ORIGINAL_STATUSES, ...self::LIFECYCLE_STATUSES]);
        }
    }

    public function down(): void
    {
        if (! $this->usesMysqlEnum()) {
            return;
        }

        if (DB::table('bookings')->whereIn('status', self::LIFECYCLE_STATUSES)->exists()) {
            throw new RuntimeException('Cannot remove booking statuses while expired or no-show bookings exist.');
        }

        $this->changeStatuses(self::ORIGINAL_STATUSES);
    }

    private function usesMysqlEnum(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function changeStatuses(array $statuses): void
    {
        Schema::table('bookings', function (Blueprint $table) use ($statuses) {
            $table->enum('status', $statuses)->default('pending')->change();
        });
    }
};
