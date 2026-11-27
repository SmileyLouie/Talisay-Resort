<?php

namespace App\Support;

use App\Models\User;
use App\Rules\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Checks used when a guest creates an account: a real-looking name, an email that can
 * receive mail, and a working Philippine mobile number. Each check returns an error
 * message, or null when the value is fine.
 */
class SignupChecks
{
    /** Replaces the DNS lookup in tests: fn (string $domain): bool. */
    public static ?Closure $domainResolver = null;

    private const PLACEHOLDER_WORDS = [
        'test', 'tester', 'testing', 'sample', 'dummy', 'fake', 'qwerty', 'asdf', 'admin', 'user', 'username',
        'name', 'firstname', 'lastname', 'middlename', 'unknown', 'none', 'null', 'nobody', 'anonymous', 'noname',
        'abc', 'abcd', 'abcde', 'xyz', 'xxx', 'aaa', 'blah', 'lorem', 'ipsum',
    ];

    private const KEYBOARD_RUNS = [
        'qwer', 'asdf', 'sdfg', 'dfgh', 'fghj', 'ghjk', 'hjkl', 'zxcv', 'xcvb', 'cvbn', 'vbnm', 'tyui', 'yuio', 'uiop', 'poiu', 'lkjh', 'mnbv',
    ];

    private const CLUSTER_PAIRS = ['ck', 'ct', 'ft', 'pt', 'gn', 'kn', 'ps', 'ts', 'tz', 'ks', 'gs', 'ds', 'bs', 'cs', 'dj', 'xt'];

    private const DISPOSABLE_DOMAINS = [
        'mailinator.com', '10minutemail.com', 'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', 'yopmail.com',
        'tempmail.com', 'temp-mail.org', 'tempmail.net', 'trashmail.com', 'getnada.com', 'dispostable.com', 'maildrop.cc',
        'throwawaymail.com', 'fakeinbox.com', 'mintemail.com', 'mohmal.com', 'emailondeck.com', 'tempr.email', 'discard.email',
    ];

    private const DOMAIN_TYPOS = [
        'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmal.com' => 'gmail.com', 'gnail.com' => 'gmail.com',
        'gamil.com' => 'gmail.com', 'gmaill.com' => 'gmail.com', 'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com',
        'gmail.cm' => 'gmail.com', 'gmail.om' => 'gmail.com', 'gmailcom' => 'gmail.com', 'gmail.comm' => 'gmail.com',
        'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com', 'yahoo.co' => 'yahoo.com',
        'hotmial.com' => 'hotmail.com', 'hotmail.con' => 'hotmail.com', 'hotmal.com' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'outlook.con' => 'outlook.com', 'iclod.com' => 'icloud.com', 'icloud.con' => 'icloud.com',
    ];

    /** Form field names the live checks understand, on the website, the admin portal, and in the app. */
    public const CHECKED_FIELDS = [
        'first_name', 'middle_name', 'last_name', 'name', 'full_name', 'email', 'phone',
        'guest_first_name', 'guest_middle_name', 'guest_last_name', 'guest_name', 'guest_email', 'guest_phone',
    ];

    /**
     * Checks one field by its form name. $signup adds the "already used" email check and allows
     * mobile numbers only; elsewhere landlines pass too. $required reports an empty value, and
     * $other words the message for staff typing a guest's details.
     */
    public static function field(string $field, ?string $value, bool $signup = true, bool $required = true, bool $other = false): ?string
    {
        $empty = trim((string) $value) === '';
        $message = match (preg_replace('/^guest_/', '', $field)) {
            'first_name' => self::name($value, 'first name', $required),
            'middle_name' => self::name($value, 'middle name', false, true),
            'last_name' => self::name($value, 'last name', $required),
            'name', 'full_name' => $empty && ! $required ? null : self::fullName($value),
            'email' => $empty && ! $required ? null : self::email($value, $signup),
            'phone' => $signup || $empty ? self::phone($value, $required) : PhoneNumber::check($value),
            default => null,
        };

        return self::who($message, $other);
    }

    /** A validation rule that fails with the check's own message. */
    public static function rule(callable $check): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($check) {
            if ($message = $check($value)) {
                $fail($message);
            }
        };
    }

    /** The validation rules for a new guest account, shared by the website and the app. */
    public static function registrationRules(bool $splitName): array
    {
        $names = $splitName
            ? [
                'first_name' => ['bail', 'required', 'string', self::rule(fn ($value) => self::name($value, 'first name'))],
                'middle_name' => ['bail', 'nullable', 'string', self::rule(fn ($value) => self::name($value, 'middle name', false, true))],
                'last_name' => ['bail', 'required', 'string', self::rule(fn ($value) => self::name($value, 'last name'))],
            ]
            : ['name' => ['bail', 'required', 'string', 'max:255', self::rule(fn ($value) => self::fullName($value))]];

        return $names + [
            'email' => ['bail', 'required', 'string', 'email', 'max:255', User::uniqueActiveColumn('email'), self::rule(fn ($value) => self::email($value, false))],
            'phone' => ['bail', 'required', 'string', 'max:20', self::rule(fn ($value) => self::phone($value))],
            'password' => ['required', 'string', 'confirmed', self::password()],
        ];
    }

    /** At least 8 characters with both letters and numbers, for every new or changed password. */
    public static function password(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    /**
     * Rules for a full name typed outside sign-up. $current skips the check when an existing
     * record keeps its old value, and $other words the messages for staff typing a guest's details.
     */
    public static function nameRules(bool $required = true, ?string $current = null, bool $other = false): array
    {
        return ['bail', $required ? 'required' : 'nullable', 'string', 'max:255', self::rule(self::keep($current, fn ($value) => self::who(self::fullName($value), $other)))];
    }

    /** Rules for one part of a name (first, middle, or last). */
    public static function namePartRules(string $label, bool $required = true, bool $other = false): array
    {
        $optional = str_contains($label, 'middle');

        return ['bail', $required ? 'required' : 'nullable', 'string', 'max:60', self::rule(fn ($value) => self::who(self::name($value, $label, $required, $optional), $other))];
    }

    /** The email checks (format, typos, temporary mail, mail server) without the sign-up "already used" check. */
    public static function emailCheck(?string $current = null, bool $other = false): Closure
    {
        return self::rule(self::keep($current, fn ($value) => self::who(self::email($value, false), $other)));
    }

    public static function phoneCheck(?string $current = null, bool $other = false): Closure
    {
        return self::rule(self::keep($current, fn ($value) => self::who(self::phone($value, false), $other)));
    }

    /** Rewords a check message for staff entering someone else's details (a guest or a staff account). */
    public static function who(?string $message, bool $other): ?string
    {
        if ($message === null || ! $other) {
            return $message;
        }

        return strtr($message, [
            'Enter a personal email address' => 'Enter a real email address',
            'Enter your ' => 'Enter the ',
            'Your ' => 'The ',
            'your ' => 'the ',
            'you actually use' => 'they actually use',
            'you check often' => 'they check often',
        ]);
    }

    /** Runs a rule only when the value differs from what the record already has. */
    public static function ifChanged(?string $current, ValidationRule $rule): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($current, $rule) {
            if ($current !== null && trim((string) $value) === trim($current)) {
                return;
            }
            $rule->validate($attribute, $value, $fail);
        };
    }

    /** Skips a check when an existing record keeps the value it already has. */
    private static function keep(?string $current, callable $check): callable
    {
        return function ($value) use ($current, $check) {
            if ($current !== null && trim((string) $value) === trim($current)) {
                return null;
            }

            return $check($value);
        };
    }

    public static function joinName(?string ...$parts): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode(' ', array_map(fn ($part) => trim((string) $part), $parts))));
    }

    public static function name(?string $value, string $label, bool $required = true, bool $initialAllowed = false): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));
        if ($value === '') {
            return $required ? "Enter your {$label}." : null;
        }
        if (mb_strlen($value) > 50) {
            return "Your {$label} is too long.";
        }
        if (! preg_match("/^\p{L}[\p{L} .'\-]*$/u", $value)) {
            return "Your {$label} can only have letters, spaces, hyphens, apostrophes, and periods.";
        }

        $plain = strtolower(Str::ascii($value));
        $words = array_values(array_filter(preg_split('/[\s\-.\']+/', $plain)));
        $letters = strlen(implode('', $words));
        if ($letters < 2 && ! $initialAllowed) {
            return "Enter your full {$label}, not just an initial.";
        }

        foreach ($words as $word) {
            if (in_array($word, self::PLACEHOLDER_WORDS, true)) {
                return "Enter your real {$label}.";
            }
            if (self::looksMadeUp($word)) {
                return "Enter a valid {$label} as it appears on your ID.";
            }
        }

        return null;
    }

    /** First, middle, and last name together, or a single full name from older app versions. */
    public static function fullName(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 'Enter your name.';
        }
        if (count(preg_split('/\s+/', $value)) < 2) {
            return 'Enter both your first and last name.';
        }

        return self::name($value, 'name', true, true);
    }

    public static function email(?string $value, bool $checkTaken = true): ?string
    {
        $value = strtolower(trim((string) $value));
        if ($value === '') {
            return 'Enter your email address.';
        }
        if (mb_strlen($value) > 255 || ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email address.';
        }

        [$local, $domain] = explode('@', $value, 2);
        if (isset(self::DOMAIN_TYPOS[$domain])) {
            return 'Did you mean '.$local.'@'.self::DOMAIN_TYPOS[$domain].'? Check the spelling of your email.';
        }
        if (in_array($domain, self::DISPOSABLE_DOMAINS, true)) {
            return 'Temporary email addresses are not accepted. Use an email you check often.';
        }

        $base = strtolower(explode('+', $local)[0]);
        if (in_array(str_replace(['.', '_', '-'], '', $base), self::PLACEHOLDER_WORDS, true)) {
            return 'Enter a personal email address, not a placeholder.';
        }
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $bare = str_replace('.', '', $base);
            if (! preg_match('/^[a-z0-9.]+$/', $base) || strlen($bare) < 6 || strlen($bare) > 30 || str_starts_with($base, '.') || str_ends_with($base, '.') || str_contains($base, '..')) {
                return 'That is not a valid Gmail address. Gmail names have 6 to 30 letters, numbers, or periods.';
            }
        }
        if (in_array($domain, ['yahoo.com', 'ymail.com', 'yahoo.com.ph'], true) && ! preg_match('/^[a-z][a-z0-9_.]{3,31}$/', $base)) {
            return 'That is not a valid Yahoo address. Check the spelling of your email.';
        }

        if (config('services.signup.email_dns', true) && ! self::domainReceivesMail($domain)) {
            return "We could not find an email server for {$domain}. Check the spelling of your email.";
        }

        if ($checkTaken && User::where('email', $value)->whereNull('deleted_at')->exists()) {
            return 'An account already uses this email. Log in instead, or use another email.';
        }

        return null;
    }

    /** Turns 0917 482 1937, +63 917 123 4567, or 639171234567 into 09171234567. */
    public static function normalizePhone(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }
        if (str_starts_with($digits, '9') && strlen($digits) === 10) {
            return '0'.$digits;
        }

        return $digits;
    }

    public static function phone(?string $value, bool $required = true): ?string
    {
        if (trim((string) $value) === '') {
            return $required ? 'Enter your mobile number.' : null;
        }
        if (preg_match('/[^0-9+()\-\s]/', (string) $value)) {
            return 'Use numbers only.';
        }

        $number = self::normalizePhone($value);
        if (! preg_match('/^0(9\d{2}|813|817|895|896|897|898)\d{7}$/', $number) || preg_match('/^090[0-4]/', $number)) {
            return 'Enter a valid 11-digit Philippine mobile number.';
        }

        $subscriber = substr($number, 4);
        if (preg_match('/(\d)\1{5,}/', $number) || count(array_unique(str_split($subscriber))) <= 2 || self::isRun($subscriber)) {
            return 'This mobile number looks made up. Enter the number you actually use.';
        }

        return null;
    }

    private static function looksMadeUp(string $word): bool
    {
        $length = strlen($word);
        if ($length <= 1) {
            return false;
        }
        if (preg_match('/(.)\1\1/', $word) || preg_match('/(.{3,})\1/', $word) || preg_match('/(.{2})\1\1/', $word)) {
            return true;
        }
        foreach (self::KEYBOARD_RUNS as $run) {
            if (str_contains($word, $run)) {
                return true;
            }
        }
        if (! preg_match('/[aeiouy]/', $word) && $word !== 'ng') {
            return true;
        }
        if (preg_match('/[^aeiouy]{5,}/', $word)) {
            return true;
        }

        $rare = 0;
        for ($i = 0; $i < $length - 1; $i++) {
            $first = $word[$i];
            $second = $word[$i + 1];
            if (str_contains('aeiouy', $first) || str_contains('aeiouy', $second) || $first === $second) {
                continue;
            }
            if (str_contains('hlrw', $second) || str_contains('lrmns', $first) || in_array($first.$second, self::CLUSTER_PAIRS, true)) {
                continue;
            }
            $rare++;
        }

        return $rare >= 3 || ($rare >= 2 && $rare / $length >= 0.25);
    }

    private static function isRun(string $digits): bool
    {
        $up = $down = true;
        for ($i = 1; $i < strlen($digits); $i++) {
            $step = (int) $digits[$i] - (int) $digits[$i - 1];
            $up = $up && $step === 1;
            $down = $down && $step === -1;
        }

        return $up || $down;
    }

    private static function domainReceivesMail(string $domain): bool
    {
        if (self::$domainResolver) {
            return (bool) (self::$domainResolver)($domain);
        }

        // Mail servers only: some registries, like .ph, answer every unregistered name with a parking address.
        $records = @dns_get_record($domain.'.', DNS_MX) ?: [];
        foreach ($records as $record) {
            $target = rtrim((string) ($record['target'] ?? ''), '.');
            if ($target !== '') {
                return true;
            }
        }

        return false;
    }
}
