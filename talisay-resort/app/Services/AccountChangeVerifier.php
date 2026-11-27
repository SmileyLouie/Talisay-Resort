<?php

namespace App\Services;

use App\Models\AccountChangeCode;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountChangeCode as CodeMail;
use App\Notifications\AccountChanged;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Holds email, phone, and password changes until the account owner enters the
 * 6-digit code sent by email. A new email address receives the code itself, which
 * proves the owner can read it. Phone and password codes go to the current email.
 */
class AccountChangeVerifier
{
    public const PURPOSES = ['contact', 'password'];
    public const MINUTES = 10;
    public const MAX_TRIES = 5;
    public const RESEND_SECONDS = 60;

    /** Starts an email and/or phone change. Returns null when neither value actually changes. */
    public function startContact(User $user, array $input): ?AccountChangeCode
    {
        $changes = [];
        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && strcasecmp($email, (string) $user->email) !== 0) {
            $changes['email'] = $email;
        }
        if (array_key_exists('phone', $input)) {
            $phone = trim((string) $input['phone']);
            if ($phone !== trim((string) $user->phone)) {
                $changes['phone'] = $phone === '' ? null : $phone;
            }
        }

        if ($changes === []) {
            return null;
        }

        return $this->start($user, 'contact', $changes, $changes['email'] ?? $user->email);
    }

    public function startPassword(User $user, string $password): AccountChangeCode
    {
        return $this->start($user, 'password', ['password_hash' => Hash::make($password)], $user->email);
    }

    public function pending(User $user, string $purpose): ?AccountChangeCode
    {
        $row = AccountChangeCode::where('user_id', $user->id)->where('purpose', $purpose)->first();

        return $row && ! $row->isExpired() ? $row : null;
    }

    public function resend(User $user, string $purpose): AccountChangeCode
    {
        $row = $this->pendingOrFail($user, $purpose);
        $wait = $this->resendIn($row);
        if ($wait > 0) {
            throw ValidationException::withMessages(['code' => "Wait {$wait} seconds before asking for a new code."]);
        }

        return $this->start($user, $purpose, $row->payload, $row->sent_to);
    }

    /** Checks the code and saves the change. Returns what changed, such as "email address". */
    public function confirm(User $user, string $purpose, string $code): string
    {
        $row = $this->pendingOrFail($user, $purpose);

        if (! Hash::check(preg_replace('/\D/', '', $code), $row->code_hash)) {
            $row->increment('attempts');
            $left = self::MAX_TRIES - $row->attempts;
            if ($left <= 0) {
                $row->delete();
                throw ValidationException::withMessages(['code' => 'Too many wrong codes. Make the change again to get a new code.']);
            }
            throw ValidationException::withMessages(['code' => 'That code is not right. '.$left.' '.($left === 1 ? 'try' : 'tries').' left.']);
        }

        $row->delete();

        return $this->apply($user, $purpose, $row->payload);
    }

    public function cancel(User $user, string $purpose): void
    {
        AccountChangeCode::where('user_id', $user->id)->where('purpose', $purpose)->delete();
    }

    /** What a page or the app shows while a code is waiting, or null when none is. */
    public function describe(User $user, string $purpose): ?array
    {
        $row = $this->pending($user, $purpose);
        if (! $row) {
            return null;
        }
        $payload = $row->payload;

        return [
            'purpose'    => $purpose,
            'what'       => $this->what($purpose, $payload),
            'sent_to'    => self::mask($row->sent_to),
            'new_email'  => $payload['email'] ?? null,
            'new_phone'  => array_key_exists('phone', $payload) ? ($payload['phone'] ?? '') : null,
            'expires_at' => $row->expires_at->toIso8601String(),
            'resend_in'  => $this->resendIn($row),
            'minutes'    => self::MINUTES,
        ];
    }

    /** Hides most of an address, so "kierloui@gmail.com" shows as "ki******@gmail.com". */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $keep = mb_strlen($name) > 2 ? 2 : 1;

        return mb_substr($name, 0, $keep).str_repeat('*', max(3, mb_strlen($name) - $keep)).'@'.$domain;
    }

    public function what(string $purpose, array $payload): string
    {
        if ($purpose === 'password') {
            return 'password';
        }
        $parts = [];
        if (array_key_exists('email', $payload)) {
            $parts[] = 'email address';
        }
        if (array_key_exists('phone', $payload)) {
            $parts[] = 'phone number';
        }

        return implode(' and ', $parts) ?: 'contact details';
    }

    private function start(User $user, string $purpose, array $payload, string $sendTo): AccountChangeCode
    {
        $code = (string) random_int(100000, 999999);

        $row = AccountChangeCode::updateOrCreate(
            ['user_id' => $user->id, 'purpose' => $purpose],
            [
                'payload'    => $payload,
                'sent_to'    => $sendTo,
                'code_hash'  => Hash::make($code),
                'attempts'   => 0,
                'sent_at'    => now(),
                'expires_at' => now()->addMinutes(self::MINUTES),
            ]
        );

        try {
            Notification::route('mail', $sendTo)->notify(new CodeMail($code, $this->what($purpose, $payload), $user->name, self::MINUTES));
        } catch (\Throwable $e) {
            Log::warning('Account change code could not be emailed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            $row->delete();
            throw ValidationException::withMessages([
                $purpose === 'password' ? 'password' : 'email' => 'The verification email could not be sent right now. Try again in a few minutes.',
            ]);
        }

        return $row;
    }

    private function apply(User $user, string $purpose, array $payload): string
    {
        $what = $this->what($purpose, $payload);
        $oldEmail = $user->email;

        if ($purpose === 'password') {
            $user->forceFill(['password' => $payload['password_hash']])->save();
            AuditLog::log('password_changed', $user);
        } else {
            if (isset($payload['email'])) {
                $check = Validator::make(['email' => $payload['email']], ['email' => [User::uniqueActiveColumn('email', $user->id)]]);
                if ($check->fails()) {
                    throw ValidationException::withMessages(['code' => 'Another account started using '.$payload['email'].' while the code was waiting. Choose a different email.']);
                }
                $user->forceFill(['email' => $payload['email'], 'email_verified_at' => now()]);
            }
            if (array_key_exists('phone', $payload)) {
                $user->phone = $payload['phone'];
            }
            $user->save();
            AuditLog::log('contact_details_changed', $user, ['email' => $oldEmail], array_intersect_key($payload, array_flip(['email', 'phone'])));
        }

        try {
            Notification::route('mail', $oldEmail)->notify(new AccountChanged($what, $user->name));
        } catch (\Throwable $e) {
            Log::warning('Account change notice could not be emailed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        return $what;
    }

    private function pendingOrFail(User $user, string $purpose): AccountChangeCode
    {
        $row = $this->pending($user, $purpose);
        if (! $row) {
            $this->cancel($user, $purpose);
            throw ValidationException::withMessages(['code' => 'This code has expired. Make the change again to get a new code.']);
        }

        return $row;
    }

    private function resendIn(AccountChangeCode $row): int
    {
        return max(0, self::RESEND_SECONDS - (int) floor($row->sent_at->diffInSeconds(now(), true)));
    }
}
