<?php

namespace App\Support;

use App\Models\PracticeWallet;
use App\Services\XenditService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Practice GCash wallets for Xendit test mode. They are not real GCash accounts:
 * the numbers and PINs only work on this site, and only while the Xendit key is a test key.
 */
class PracticeGcash
{
    public const STARTING_BALANCE = 50000;

    /** [mobile number, account name, 4-digit PIN] */
    public const ACCOUNTS = [
        ['09171230001', 'Juan Dela Cruz', '1234'],
        ['09171230002', 'Maria Santos', '2345'],
        ['09171230003', 'Jose Reyes', '3456'],
        ['09171230004', 'Ana Garcia', '4567'],
        ['09171230005', 'Mark Bautista', '5678'],
        ['09171230006', 'Liza Mendoza', '6789'],
        ['09171230007', 'Carlo Ramos', '1357'],
        ['09171230008', 'Grace Villanueva', '2468'],
        ['09171230009', 'Paolo Aquino', '9876'],
        ['09171230010', 'Joy Castillo', '4321'],
    ];

    /** Only in Xendit test mode, so a practice PIN can never stand in for real money. */
    public static function enabled(): bool
    {
        return app(XenditService::class)->mode() === 'test'
            && Schema::hasTable('practice_wallets');
    }

    public static function normalize(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public static function find(?string $number): ?PracticeWallet
    {
        $number = static::normalize($number);

        return preg_match('/^09\d{9}$/', $number) ? PracticeWallet::where('number', $number)->first() : null;
    }

    public static function checkPin(PracticeWallet $wallet, ?string $pin): bool
    {
        return is_string($pin) && preg_match('/^\d{4}$/', $pin) && Hash::check($pin, $wallet->pin_hash);
    }

    /** 0917 123 0001 */
    public static function display(string $number): string
    {
        return preg_match('/^(\d{4})(\d{3})(\d{4})$/', $number, $m) ? "{$m[1]} {$m[2]} {$m[3]}" : $number;
    }

    /** 0917 *** 0001 */
    public static function masked(string $number): string
    {
        return preg_match('/^(\d{4})\d{3}(\d{4})$/', $number, $m) ? "{$m[1]} *** {$m[2]}" : $number;
    }
}
