<?php

use App\Services\AutomationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('resort:automate {group=all : frequent, hourly, daily, or all}', function () {
    $service = app(AutomationService::class);
    $group = (string) $this->argument('group');
    $groups = $group === 'all' ? ['frequent', 'hourly', 'daily'] : [$group];

    foreach ($groups as $name) {
        if (! in_array($name, ['frequent', 'hourly', 'daily'], true)) {
            $this->error("Unknown group {$name}. Use frequent, hourly, daily, or all.");

            return 1;
        }
        foreach ($service->{'run' . ucfirst($name)}() as $job => $count) {
            $this->line(str_pad(str_replace('_', ' ', $job), 22) . $count);
        }
    }

    return 0;
})->purpose('Run the resort automation jobs (holds, no-shows, check-outs, reminders, cleanup)');

Artisan::command('bookings:expire-unpaid', function () {
    $released = app(AutomationService::class)->releaseUnpaidHolds();
    $this->info("Released {$released} unpaid reservation(s).");
})->purpose('Release rooms held by unpaid online bookings (uses the hold time in System Settings)');

Artisan::command('bookings:expire-holds', function () {
    $result = app(\App\Services\ExpirationService::class)->processDue();
    $this->info(sprintf(
        'Expired bookings=%d extensions=%d reminders=%d holds=%d',
        $result['bookings'],
        $result['extensions'],
        $result['reminders'],
        $result['holds_released']
    ));
})->purpose('Expire unpaid booking/extension temporary holds after rechecking payments');

Schedule::command('bookings:expire-holds')->everyMinute()->withoutOverlapping(5);
Schedule::command('resort:automate frequent')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('resort:automate hourly')->hourly()->withoutOverlapping(10);
Schedule::command('resort:automate daily')->dailyAt('03:00')->withoutOverlapping(10);

Artisan::command('integration:retry', function () {
    $done = app(\App\Services\SupabaseSyncService::class)->retryPending();
    $this->info("Retried outbox. Completed {$done}.");
})->purpose('Retry failed Supabase synchronization jobs');

Schedule::command('integration:retry')->everyFiveMinutes();

Artisan::command('privacy:purge-expired-id-proofs', function () {
    $days = \App\Support\ResortPolicy::idProofRetentionDays();
    $cutoff = now('Asia/Manila')->subDays($days);
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    $mask = static function (?string $num): ?string {
        $clean = trim((string) $num);
        if ($clean === '' || str_starts_with($clean, '****')) {
            return $clean !== '' ? $clean : null;
        }
        $tail = mb_substr($clean, -4);
        return '****' . $tail;
    };

    $purgedBookings = 0;
    $bookings = \App\Models\Booking::query()
        ->whereNotNull('discount_proof_path')
        ->whereIn('status', [
            \App\Models\Booking::STATUS_CHECKED_OUT,
            \App\Models\Booking::STATUS_COMPLETED,
            \App\Models\Booking::STATUS_CANCELLED,
            \App\Models\Booking::STATUS_EXPIRED,
            \App\Models\Booking::STATUS_NO_SHOW,
        ])
        ->where(function ($q) use ($cutoff) {
            $q->where('checked_out_at', '<=', $cutoff)
                ->orWhere(function ($sub) use ($cutoff) {
                    $sub->whereNull('checked_out_at')->where('updated_at', '<=', $cutoff);
                });
        })
        ->get();

    foreach ($bookings as $b) {
        if ($b->discount_proof_path && $disk->exists($b->discount_proof_path)) {
            $disk->delete($b->discount_proof_path);
        }
        $b->update([
            'discount_proof_path' => null,
            'discount_id_number'  => $mask($b->discount_id_number),
        ]);
        \App\Models\AuditLog::log('id_proof_purged_privacy', $b, null, [
            'retention_days' => $days,
            'masked_id'      => $b->discount_id_number,
        ]);
        $purgedBookings++;
    }

    $purgedClaims = 0;
    if (\App\Models\BookingDiscountClaim::ready()) {
        $claims = \App\Models\BookingDiscountClaim::query()
            ->whereNotNull('proof_path')
            ->whereHas('booking', function ($q) use ($cutoff) {
                $q->whereIn('status', [
                    \App\Models\Booking::STATUS_CHECKED_OUT,
                    \App\Models\Booking::STATUS_COMPLETED,
                    \App\Models\Booking::STATUS_CANCELLED,
                    \App\Models\Booking::STATUS_EXPIRED,
                    \App\Models\Booking::STATUS_NO_SHOW,
                ])->where(function ($sub) use ($cutoff) {
                    $sub->where('checked_out_at', '<=', $cutoff)
                        ->orWhere(function ($s2) use ($cutoff) {
                            $s2->whereNull('checked_out_at')->where('updated_at', '<=', $cutoff);
                        });
                });
            })
            ->get();

        foreach ($claims as $c) {
            if ($c->proof_path && $disk->exists($c->proof_path)) {
                $disk->delete($c->proof_path);
            }
            $c->update([
                'proof_path' => null,
                'id_number'  => $mask($c->id_number) ?: '****',
            ]);
            $purgedClaims++;
        }
    }

    $this->info("RA 10173 purge complete (retention={$days}d): bookings={$purgedBookings}, claims={$purgedClaims}");
})->purpose('Purge expired Senior/PWD/Student ID proof photos per RA 10173 retention policy');

Schedule::command('privacy:purge-expired-id-proofs')->dailyAt('03:15')->withoutOverlapping(15);
