<?php

use App\Exceptions\BookingConflictException;
use App\Http\Controllers\WebRefundController;
use App\Models\AccommodationUnit;
use App\Models\Booking;
use App\Models\CashFlowEntry;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'broadcasting.default' => 'null',
    'queue.default' => 'sync',
    'cache.default' => 'array',
    'mail.default' => 'array',
]);

if (! app()->environment('testing') || DB::getDriverName() !== 'mysql'
    || DB::getDatabaseName() !== 'talisay_phase2_test' || config('database.connections.mysql.host') !== '127.0.0.1'
    || (int) config('database.connections.mysql.port') !== 33417) {
    throw new RuntimeException('Use the isolated loopback MySQL test instance on port 33417.');
}

function bookingInput(AccommodationUnit $unit, int $user, string $gateway): array
{
    return [
        'unit' => $unit, 'user_id' => $user, 'guests_count' => 2, 'payment_method' => $gateway,
        'check_in' => now()->addDays(15)->toDateString(), 'check_out' => now()->addDays(16)->toDateString(),
    ];
}

if (($argv[1] ?? null) === 'reserve') {
    file_put_contents($argv[4], 'ready');
    try {
        app(BookingService::class)->createRegular(bookingInput(AccommodationUnit::findOrFail($argv[2]), (int) $argv[3], 'cash'));
        fwrite(STDOUT, "created\n");
    } catch (BookingConflictException) {
        fwrite(STDOUT, "conflict\n");
    }
    exit;
}

if (($argv[1] ?? null) === 'payout') {
    $staff = User::findOrFail($argv[3]);
    $request = Request::create('/refunds/'.$argv[2].'/mark-refunded', 'POST', ['payout_reference' => 'CONCURRENT-TEST-0001']);
    $request->setUserResolver(fn () => $staff);
    Auth::setUser($staff);
    app()->instance('request', $request);
    file_put_contents($argv[4], 'ready');
    try {
        app(WebRefundController::class)->markRefunded($request, RefundRequest::findOrFail($argv[2]));
        fwrite(STDOUT, "recorded\n");
    } catch (ValidationException $e) {
        fwrite(STDOUT, array_key_exists('payout_reference', $e->errors()) ? "duplicate\n" : throw $e);
    }
    exit;
}

function race(array $commands, Closure $hold): array
{
    DB::beginTransaction();
    try {
        $hold();
        $signals = array_map(fn () => tempnam(sys_get_temp_dir(), 'talisay-race-'), $commands);
        $children = [];
        foreach ($commands as $i => $args) {
            $child = new Process([PHP_BINARY, __FILE__, ...$args, $signals[$i]]);
            $child->setTimeout(60);
            $child->start();
            $children[] = $child;
        }
        $deadline = microtime(true) + 25;
        do {
            $ready = true;
            foreach ($children as $i => $child) {
                clearstatcache(true, $signals[$i]);
                if (filesize($signals[$i]) === 0) {
                    if (! $child->isRunning() || microtime(true) > $deadline) {
                        throw new RuntimeException('Worker did not reach barrier: '.$child->getErrorOutput().$child->getOutput());
                    }
                    $ready = false;
                }
            }
            if (! $ready) {
                usleep(50000);
            }
        } while (! $ready);
        DB::commit();
    } catch (Throwable $e) {
        DB::rollBack();
        throw $e;
    }

    $results = [];
    foreach ($children as $child) {
        if ($child->wait() !== 0) {
            throw new RuntimeException($child->getErrorOutput().$child->getOutput());
        }
        $results[] = trim(str_replace('ready', '', $child->getOutput()));
    }
    foreach ($signals as $signal) {
        unlink($signal);
    }
    sort($results);

    return $results;
}

if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$guest = User::factory()->create(['role' => 'tourist']);
$staff = User::factory()->create(['role' => 'admin']);
$unit = fn (string $name) => AccommodationUnit::create([
    'unit_number' => $name, 'unit_type' => 'room', 'variant' => 'normal',
    'max_occupancy' => 4, 'price_per_night' => 1000, 'is_available' => true,
]);
$contended = $unit('RACE-ROOM-2');
$results = race([
    ['reserve', $contended->id, $guest->id],
    ['reserve', $contended->id, $guest->id],
], fn () => AccommodationUnit::whereKey($contended->id)->lockForUpdate()->firstOrFail());
if ($results !== ['conflict', 'created'] || Booking::where('accommodation_unit_id', $contended->id)->count() !== 1) {
    throw new RuntimeException('Concurrent booking test failed: '.json_encode($results));
}
fwrite(STDOUT, "Concurrent reservation: one commit and one availability conflict.\n");

$refundIds = [];
foreach (['REFUND-RACE-1', 'REFUND-RACE-2'] as $name) {
    $booking = app(BookingService::class)->createRegular(bookingInput($unit($name), $guest->id, 'gcash'));
    app(BookingService::class)->approvePayment($booking->payment);
    app(BookingService::class)->cancel($booking->fresh(), 'Isolated payout test');
    $refund = $booking->refundRequests()->sole();
    $refund->update(['status' => RefundRequest::STATUS_APPROVED, 'approved_amount' => $refund->refund_amount]);
    $refundIds[] = $refund->id;
}

$results = race(array_map(fn ($id) => ['payout', $id, $staff->id], $refundIds),
    fn () => Payment::whereIn('id', RefundRequest::whereKey($refundIds)->pluck('payment_id'))->orderBy('id')->lockForUpdate()->get());
if ($results !== ['duplicate', 'recorded']
    || RefundRequest::whereKey($refundIds)->where('status', RefundRequest::STATUS_REFUNDED)->count() !== 1
    || CashFlowEntry::where('source_type', RefundRequest::class)->whereIn('source_id', $refundIds)->count() !== 1) {
    throw new RuntimeException('Concurrent payout test failed: '.json_encode($results));
}
fwrite(STDOUT, "Concurrent duplicate payout: one disbursement and one cash-flow entry.\n");
