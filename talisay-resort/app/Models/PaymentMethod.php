<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

#[Fillable(['code', 'name', 'kind', 'instructions', 'account_name', 'account_number', 'qr_path', 'icon', 'is_system', 'is_active', 'sort_order'])]

class PaymentMethod extends Model
{
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public static function ready(): bool
    {
        return Schema::hasTable((new static)->getTable());
    }

    /** Guest / online booking offers: Card, resort GCash, and GoTyme. */
    public const GUEST_CODES = ['card', 'gcash', 'gotyme'];

    /** Front-desk Manual booking also allows Cash on arrival. */
    public const DESK_CODES = ['cash', 'card', 'gcash', 'gotyme'];

    /** Kinds shown in File Maintenance → Payments (not the full preset list). */
    public const OFFERED_KINDS = ['gateway', 'cash', 'ewallet', 'bank'];

    public const DEFAULT_GCASH_NAME = 'LOUIE JAY CALACAT';

    public const DEFAULT_GCASH_NUMBER = '09631180498';

    public const DEFAULT_GOTYME_NAME = 'LOUIE JAY CALACAT';

    public const DEFAULT_GOTYME_NUMBER = '09631180498';

    public const DEFAULT_CARD_NAME = 'LOUIE JAY CALACAT';

    public const DEFAULT_CARD_NUMBER = '4532 0198 7654 3210';

    /**
     * Payment methods guests can choose online (no cash on arrival).
     * Pass $forDesk = true for Manual booking at the front desk.
     */
    public static function catalog(bool $forDesk = false): \Illuminate\Support\Collection
    {
        $codes = $forDesk ? self::DESK_CODES : self::GUEST_CODES;

        if (! static::ready()) {
            return static::catalogFallback($forDesk);
        }

        static::ensureGuestMethods();

        $rows = static::active()->get()
            ->filter(fn (self $row) => $row->is_active && in_array($row->code, $codes, true))
            ->sortBy(fn (self $row) => array_search($row->code, $codes, true))
            ->values();

        return $rows->isEmpty() ? static::catalogFallback($forDesk) : $rows;
    }

    public static function guestCatalog(): \Illuminate\Support\Collection
    {
        return static::catalog(false);
    }

    /** Manual booking at the desk: Cash on arrival, Card, and GCash. */
    public static function deskCatalog(): \Illuminate\Support\Collection
    {
        return static::catalog(true);
    }

    /**
     * The resort's own e-wallet and bank accounts. Guests pick one under "Online payment",
     * send the money, then submit the reference number and receipt for the admin to verify.
     */
    public static function wallets(): \Illuminate\Support\Collection
    {
        if (! static::ready()) {
            return collect();
        }

        return static::active()
            ->whereIn('kind', ['ewallet', 'bank', 'online'])
            ->get()
            ->filter(fn (self $row) => $row->receivingNumber() !== '')
            ->values();
    }

    public function qrUrl(): ?string
    {
        return $this->qr_path ? '/storage/'.ltrim($this->qr_path, '/') : null;
    }

    public static function withGateways(): \Illuminate\Support\Collection
    {
        return static::catalog();
    }

    public static function gatewayConnected(): bool
    {
        return app(\App\Services\XenditService::class)->configured();
    }

    public static function gatewayMethods(): array
    {
        return [
            ['code' => 'xendit_qrph', 'name' => 'QR Ph', 'kind' => 'gateway', 'icon' => 'bi-qr-code-scan', 'sort_order' => 0, 'instructions' => 'Scan the QR Ph code with GCash, Maya, or any bank app. Your booking is confirmed as soon as the payment goes through.'],
            ['code' => 'xendit_gcash', 'name' => 'GCash (Xendit)', 'kind' => 'gateway', 'icon' => 'bi-phone-fill', 'sort_order' => 1, 'instructions' => 'Log in with your GCash number and MPIN to pay. Your booking is confirmed as soon as the payment goes through.'],
            ['code' => 'xendit', 'name' => 'Card', 'kind' => 'gateway', 'icon' => 'bi-credit-card-fill', 'sort_order' => 2, 'instructions' => 'Pay with a debit or credit card on Xendit\'s secure page. Your booking is confirmed automatically.'],
        ];
    }

    /** Adds Xendit methods, Cash on arrival, and the resort GCash account if they are missing. */
    public static function ensureGuestMethods(): void
    {
        if (! static::ready()) {
            return;
        }

        static::ensureGatewayMethods();

        static::query()->firstOrCreate(
            ['code' => 'cash'],
            [
                'name' => 'Cash on arrival',
                'kind' => 'cash',
                'icon' => 'bi-cash-stack',
                'sort_order' => 50,
                'instructions' => 'Pay in full at the front desk when you check in.',
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $card = static::query()->firstOrCreate(
            ['code' => 'card'],
            [
                'name' => 'Card',
                'kind' => 'card',
                'icon' => 'bi-credit-card-fill',
                'sort_order' => 20,
                'instructions' => 'Enter your card details to pay automatically to the resort admin card account.',
                'account_name' => self::DEFAULT_CARD_NAME,
                'account_number' => self::DEFAULT_CARD_NUMBER,
                'is_system' => true,
                'is_active' => true,
            ]
        );
        $cardDirty = false;
        if ($card->kind !== 'card') {
            $card->kind = 'card';
            $card->name = $card->name ?: 'Card';
            $cardDirty = true;
        }
        if (trim((string) $card->account_name) === '') {
            $card->account_name = self::DEFAULT_CARD_NAME;
            $cardDirty = true;
        }
        if (trim((string) $card->account_number) === '') {
            $card->account_number = self::DEFAULT_CARD_NUMBER;
            $cardDirty = true;
        }
        if (str_contains((string) $card->instructions, 'last 4 digits') || str_contains((string) $card->instructions, 'upload the transaction reference')) {
            $card->instructions = 'Enter your card details to pay automatically to the resort admin card account.';
            $cardDirty = true;
        }
        if ($cardDirty) {
            $card->save();
        }
        if (trim((string) SystemSetting::get('card_name', '')) === '') {
            SystemSetting::set('card_name', (string) $card->account_name);
        }
        if (trim((string) SystemSetting::get('card_number', '')) === '') {
            SystemSetting::set('card_number', (string) $card->account_number);
        }

        $gcash = static::query()->firstOrCreate(
            ['code' => 'gcash'],
            [
                'name' => 'GCash',
                'kind' => 'ewallet',
                'icon' => 'bi-phone-fill',
                'sort_order' => 10,
                'instructions' => 'Pay the resort GCash account, then upload the 13-digit reference and receipt.',
                'account_name' => self::DEFAULT_GCASH_NAME,
                'account_number' => self::DEFAULT_GCASH_NUMBER,
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $dirty = false;
        if (trim((string) $gcash->account_name) === '') {
            $gcash->account_name = self::DEFAULT_GCASH_NAME;
            $dirty = true;
        }
        if (trim((string) $gcash->account_number) === '') {
            $gcash->account_number = self::DEFAULT_GCASH_NUMBER;
            $dirty = true;
        }
        if ($dirty) {
            $gcash->save();
        }

        if (trim((string) SystemSetting::get('gcash_name', '')) === '') {
            SystemSetting::set('gcash_name', (string) $gcash->account_name);
        }
        if (trim((string) SystemSetting::get('gcash_number', '')) === '') {
            SystemSetting::set('gcash_number', (string) $gcash->account_number);
        }

        $gotyme = static::query()->firstOrCreate(
            ['code' => 'gotyme'],
            [
                'name' => 'GoTyme',
                'kind' => 'bank',
                'icon' => 'bi-bank',
                'sort_order' => 15,
                'instructions' => 'Send the exact amount to the resort GoTyme account, then upload the transaction reference and receipt.',
                'account_name' => self::DEFAULT_GOTYME_NAME,
                'account_number' => self::DEFAULT_GOTYME_NUMBER,
                'is_system' => true,
                'is_active' => true,
            ]
        );

        $gotymeDirty = false;
        if (trim((string) $gotyme->account_name) === '') {
            $gotyme->account_name = self::DEFAULT_GOTYME_NAME;
            $gotymeDirty = true;
        }
        if (trim((string) $gotyme->account_number) === '') {
            $gotyme->account_number = self::DEFAULT_GOTYME_NUMBER;
            $gotymeDirty = true;
        }
        if (! $gotyme->is_system) {
            $gotyme->is_system = true;
            $gotymeDirty = true;
        }
        if ($gotymeDirty) {
            $gotyme->save();
        }

        if (trim((string) SystemSetting::get('gotyme_name', '')) === '') {
            SystemSetting::set('gotyme_name', (string) $gotyme->account_name);
        }
        if (trim((string) SystemSetting::get('gotyme_number', '')) === '') {
            SystemSetting::set('gotyme_number', (string) $gotyme->account_number);
        }
    }

    /** Adds the Xendit methods if they are missing. Existing rows keep the admin's edits. */
    public static function ensureGatewayMethods(): void
    {
        if (! static::ready()) {
            return;
        }

        foreach (static::gatewayMethods() as $method) {
            static::query()->firstOrCreate(['code' => $method['code']], $method + ['is_system' => true, 'is_active' => true]);
        }
    }

    public static function isGateway(?string $code): bool
    {
        return static::kindOf($code) === 'gateway';
    }

    public static function lookup(?string $code): ?self
    {
        if (! static::ready() || $code === null || $code === '') {
            return null;
        }

        return static::query()->where('code', $code)->first();
    }

    public static function labels(): array
    {
        if (! static::ready()) {
            return static::catalogFallback()->mapWithKeys(fn ($row) => [$row->code => $row->name])->all();
        }

        $labels = static::query()->orderBy('sort_order')->pluck('name', 'code')->all();
        return $labels
            + static::catalogFallback()->mapWithKeys(fn ($row) => [$row->code => $row->name])->all()
            + ['gcash' => 'GCash', 'card' => 'Card', 'gotyme' => 'GoTyme'];
    }

    public function offeredToGuests(): bool
    {
        return $this->is_active && in_array($this->code, self::GUEST_CODES, true);
    }

    public function offeredAtDesk(): bool
    {
        return $this->is_active && in_array($this->code, self::DESK_CODES, true);
    }

    public function receivingNumber(): string
    {
        $number = trim((string) $this->account_number);
        if ($number === '' && $this->code === 'gcash') {
            $number = trim((string) SystemSetting::get('gcash_number', self::DEFAULT_GCASH_NUMBER));
        } elseif ($number === '' && $this->code === 'gotyme') {
            $number = trim((string) SystemSetting::get('gotyme_number', self::DEFAULT_GOTYME_NUMBER));
        } elseif ($number === '' && $this->code === 'card') {
            $number = trim((string) SystemSetting::get('card_number', self::DEFAULT_CARD_NUMBER));
        }

        if ($number !== '') {
            return $number;
        }

        return match ($this->code) {
            'gcash' => self::DEFAULT_GCASH_NUMBER,
            'gotyme' => self::DEFAULT_GOTYME_NUMBER,
            'card' => self::DEFAULT_CARD_NUMBER,
            default => '',
        };
    }

    public function receivingName(): string
    {
        $name = trim((string) $this->account_name);
        if ($name === '' && $this->code === 'gcash') {
            $name = trim((string) SystemSetting::get('gcash_name', self::DEFAULT_GCASH_NAME));
        } elseif ($name === '' && $this->code === 'gotyme') {
            $name = trim((string) SystemSetting::get('gotyme_name', self::DEFAULT_GOTYME_NAME));
        } elseif ($name === '' && $this->code === 'card') {
            $name = trim((string) SystemSetting::get('card_name', self::DEFAULT_CARD_NAME));
        }

        if ($name !== '') {
            return $name;
        }

        return match ($this->code) {
            'gcash' => self::DEFAULT_GCASH_NAME,
            'gotyme' => self::DEFAULT_GOTYME_NAME,
            'card' => self::DEFAULT_CARD_NAME,
            default => '',
        };
    }

    public static function details(object $method): array
    {
        if ($method instanceof self) {
            return [
                'name' => $method->receivingName(),
                'number' => $method->receivingNumber(),
                'instructions' => (string) ($method->instructions ?? ''),
                'qr_url' => $method->qrUrl(),
            ];
        }

        $name = trim((string) ($method->account_name ?? ''));
        $number = trim((string) ($method->account_number ?? ''));
        if (($method->code ?? '') === 'gcash') {
            $name = $name !== '' ? $name : trim((string) SystemSetting::get('gcash_name', self::DEFAULT_GCASH_NAME));
            $number = $number !== '' ? $number : trim((string) SystemSetting::get('gcash_number', self::DEFAULT_GCASH_NUMBER));
            $name = $name !== '' ? $name : self::DEFAULT_GCASH_NAME;
            $number = $number !== '' ? $number : self::DEFAULT_GCASH_NUMBER;
        } elseif (($method->code ?? '') === 'gotyme') {
            $name = $name !== '' ? $name : trim((string) SystemSetting::get('gotyme_name', self::DEFAULT_GOTYME_NAME));
            $number = $number !== '' ? $number : trim((string) SystemSetting::get('gotyme_number', self::DEFAULT_GOTYME_NUMBER));
            $name = $name !== '' ? $name : self::DEFAULT_GOTYME_NAME;
            $number = $number !== '' ? $number : self::DEFAULT_GOTYME_NUMBER;
        } elseif (($method->code ?? '') === 'card') {
            $name = $name !== '' ? $name : trim((string) SystemSetting::get('card_name', self::DEFAULT_CARD_NAME));
            $number = $number !== '' ? $number : trim((string) SystemSetting::get('card_number', self::DEFAULT_CARD_NUMBER));
            $name = $name !== '' ? $name : self::DEFAULT_CARD_NAME;
            $number = $number !== '' ? $number : self::DEFAULT_CARD_NUMBER;
        }

        return [
            'name' => $name,
            'number' => $number,
            'instructions' => (string) ($method->instructions ?? ''),
            'qr_url' => null,
        ];
    }

    public static function kindLabel(?string $kind): string
    {
        return match ($kind) {
            'cash' => 'Cash at the resort',
            'ewallet' => 'E-wallet',
            'bank' => 'Bank transfer',
            'card' => 'Debit or credit card',
            'online' => 'Other online payment',
            'gateway' => 'Online payment',
            default => 'Payment',
        };
    }

    /**
     * Philippine options an admin can turn on. The kind decides what the guest is asked to do.
     */
    public static function presets(): array
    {
        $ewallet = 'Send the amount to this account, then upload the reference number and the receipt.';
        $bank = 'Transfer with InstaPay or PESONet, then upload the reference number and the receipt.';
        $online = 'Pay with this service, then upload the reference number and the receipt.';

        return [
            ['group' => 'E-wallets', 'code' => 'gcash', 'name' => 'GCash', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'sort_order' => 10, 'instructions' => 'Pay the resort GCash account, then upload the 13-digit reference and receipt.'],
            ['group' => 'E-wallets', 'code' => 'maya', 'name' => 'Maya', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'sort_order' => 11, 'instructions' => $ewallet],
            ['group' => 'E-wallets', 'code' => 'grabpay', 'name' => 'GrabPay', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'sort_order' => 12, 'instructions' => $ewallet],
            ['group' => 'E-wallets', 'code' => 'shopeepay', 'name' => 'ShopeePay', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'sort_order' => 13, 'instructions' => $ewallet],
            ['group' => 'E-wallets', 'code' => 'coinsph', 'name' => 'Coins.ph', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'sort_order' => 14, 'instructions' => $ewallet],
            ['group' => 'Banks', 'code' => 'bdo', 'name' => 'BDO', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 20, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'bpi', 'name' => 'BPI', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 21, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'metrobank', 'name' => 'Metrobank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 22, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'unionbank', 'name' => 'UnionBank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 23, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'landbank', 'name' => 'Landbank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 24, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'securitybank', 'name' => 'Security Bank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 25, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'rcbc', 'name' => 'RCBC', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 26, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'pnb', 'name' => 'PNB', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 27, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'chinabank', 'name' => 'China Bank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 28, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'eastwest', 'name' => 'EastWest', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 29, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'psbank', 'name' => 'PSBank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 30, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'aub', 'name' => 'Asia United Bank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 31, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'cimb', 'name' => 'CIMB', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 32, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'seabank', 'name' => 'SeaBank', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 33, 'instructions' => $bank],
            ['group' => 'Banks', 'code' => 'gotyme', 'name' => 'GoTyme', 'kind' => 'bank', 'icon' => 'bi-bank', 'sort_order' => 34, 'instructions' => $bank],
            ['group' => 'Cards and online', 'code' => 'card', 'name' => 'Debit or credit card', 'kind' => 'card', 'icon' => 'bi-credit-card-fill', 'sort_order' => 40, 'instructions' => 'The resort records the last 4 digits of the card. The full number is not stored.'],
            ['group' => 'Cards and online', 'code' => 'paypal', 'name' => 'PayPal', 'kind' => 'online', 'icon' => 'bi-globe2', 'sort_order' => 41, 'instructions' => $online],
            ['group' => 'Cards and online', 'code' => 'qrph', 'name' => 'QR Ph', 'kind' => 'online', 'icon' => 'bi-qr-code', 'sort_order' => 42, 'instructions' => 'Pay the resort QR Ph code, then upload the reference number and the receipt.'],
            ['group' => 'At the resort', 'code' => 'cash', 'name' => 'Cash on arrival', 'kind' => 'cash', 'icon' => 'bi-cash-stack', 'sort_order' => 50, 'instructions' => 'Pay in full at the front desk when you check in.'],
        ];
    }

    public static function preset(string $code): ?array
    {
        foreach (static::presets() as $preset) {
            if ($preset['code'] === $code) {
                return $preset;
            }
        }

        return null;
    }

    private static function catalogFallback(bool $forDesk = false): \Illuminate\Support\Collection
    {
        $all = collect([
            (object) ['code' => 'cash', 'name' => 'Cash on arrival', 'kind' => 'cash', 'icon' => 'bi-cash-stack', 'account_name' => null, 'account_number' => null, 'instructions' => 'Pay in full at the front desk when you check in.'],
            (object) ['code' => 'card', 'name' => 'Card', 'kind' => 'card', 'icon' => 'bi-credit-card-fill', 'account_name' => self::DEFAULT_CARD_NAME, 'account_number' => self::DEFAULT_CARD_NUMBER, 'instructions' => 'Enter your card details to pay automatically to the resort admin card account.'],
            (object) ['code' => 'gcash', 'name' => 'GCash', 'kind' => 'ewallet', 'icon' => 'bi-phone-fill', 'account_name' => self::DEFAULT_GCASH_NAME, 'account_number' => self::DEFAULT_GCASH_NUMBER, 'instructions' => 'Pay the resort GCash account, then upload the 13-digit reference and receipt.'],
            (object) ['code' => 'gotyme', 'name' => 'GoTyme', 'kind' => 'bank', 'icon' => 'bi-bank', 'account_name' => self::DEFAULT_GOTYME_NAME, 'account_number' => self::DEFAULT_GOTYME_NUMBER, 'instructions' => 'Send the exact amount to the resort GoTyme account, then upload the transaction reference and receipt.'],
        ]);

        $codes = $forDesk ? self::DESK_CODES : self::GUEST_CODES;

        return $all->filter(fn ($row) => in_array($row->code, $codes, true))->values();
    }

    public static function activeCodes(bool $forDesk = false): array
    {
        $fallback = $forDesk ? self::DESK_CODES : self::GUEST_CODES;

        return static::catalog($forDesk)->pluck('code')->unique()->values()->all() ?: $fallback;
    }

    public static function kindOf(?string $code): string
    {
        $code = (string) $code;
        $row = static::lookup($code);
        if ($row) {
            return $row->kind;
        }

        return match ($code) {
            'cash' => 'cash',
            'card' => 'card',
            'gcash', 'maya', 'grabpay', 'shopeepay', 'coinsph' => 'ewallet',
            'paypal', 'qrph' => 'online',
            'xendit', 'xendit_qrph', 'xendit_gcash' => 'gateway',
            'bdo', 'bpi', 'metrobank', 'unionbank', 'landbank', 'securitybank', 'rcbc', 'pnb', 'chinabank', 'eastwest', 'psbank', 'aub', 'cimb', 'seabank', 'gotyme' => 'bank',
            default => 'cash',
        };
    }

    public static function isCash(?string $code): bool
    {
        return static::kindOf($code) === 'cash';
    }

    public static function isCard(?string $code): bool
    {
        return static::kindOf($code) === 'card';
    }

    public static function needsProof(?string $code): bool
    {
        return in_array(static::kindOf($code), ['ewallet', 'bank', 'online'], true);
    }

    public static function allowsDownPayment(?string $code): bool
    {
        return ! static::isCash($code);
    }

    public static function methodRule(bool $required = true, bool $forDesk = false): array
    {
        $codes = array_merge(static::activeCodes($forDesk), static::wallets()->pluck('code')->all());

        // Guests may also pay through connected Xendit gateway channels.
        if (! $forDesk && static::gatewayConnected()) {
            static::ensureGatewayMethods();
            $codes = array_merge(
                $codes,
                static::query()->where('kind', 'gateway')->where('is_active', true)->pluck('code')->all()
            );
        }

        return [$required ? 'required' : 'nullable', Rule::in(array_values(array_unique($codes)))];
    }

    /** Checks the format of a transaction reference. Returns the problem, or null when it looks right. */
    public static function referenceError(string $method, string $raw): ?string
    {
        $raw = trim($raw);
        if ($method === 'gcash' && ! preg_match('/^\d{13}$/', (string) preg_replace('/\D+/', '', $raw))) {
            return 'Enter the 13-digit GCash transaction reference number.';
        }
        if ($method !== 'gcash' && ! preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/', $raw)) {
            return 'Enter the transaction reference from your receipt (letters and numbers, at least 6).';
        }

        return null;
    }

    /** The reference as it is stored: digits only for GCash, otherwise without spaces. */
    public static function normaliseReference(string $method, string $raw): string
    {
        return $method === 'gcash'
            ? (string) preg_replace('/\D+/', '', $raw)
            : strtoupper((string) preg_replace('/\s+/', '', trim($raw)));
    }

    /**
     * @param  bool  $proofNow  false when the guest sends the receipt on the payment page after booking
     */
    public static function extraRules(mixed $method, bool $proofNow = true): array
    {
        $method = is_string($method) ? $method : null;
        $proofNow = $proofNow && static::needsProof($method);

        return [
            'payment_plan' => 'nullable|in:full,down',
            'gcash_method' => 'nullable|in:qr,receipt',
            'card_last_four' => ['nullable', 'digits:4'],
            'reference_number' => [
                Rule::requiredIf(fn () => $proofNow),
                'nullable',
                'string',
                'max:40',
            ],
            'proof_image' => [
                Rule::requiredIf(fn () => $proofNow),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }

    public static function proofMessages(): array
    {
        return [
            'reference_number.required' => 'Enter the transaction reference from your receipt.',
            'reference_number.required_if' => 'Enter the transaction reference from your receipt.',
            'proof_image.required' => 'Upload the payment receipt screenshot.',
            'proof_image.required_if' => 'Upload the payment receipt screenshot.',
            'proof_image.image' => 'The receipt screenshot must be a JPG, PNG, or WEBP image.',
        ];
    }

    public static function proofError(Request $request, bool $proofNow = true): ?string
    {
        $method = is_string($request->input('payment_method')) ? $request->input('payment_method') : '';
        if (static::isGateway($method) && ! static::gatewayConnected()) {
            return 'Online card payment opens once the resort finishes connecting Xendit. Please pay with GCash for now.';
        }
        if (! $proofNow || ! static::needsProof($method)) {
            return null;
        }

        if ($message = static::referenceError($method, (string) $request->input('reference_number'))) {
            return $message;
        }
        if (! $request->hasFile('proof_image')) {
            return 'Upload the payment receipt screenshot.';
        }

        return null;
    }
}
