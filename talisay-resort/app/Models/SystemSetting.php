<?php

// ============================================================
// SystemSetting.php — Model for the 'system_settings' Table
// ============================================================
// Stores configurable key-value pairs for the resort system.
// Examples: daily_visitor_cap, cancellation_window_hours, check_in_time.
// Provides static get/set methods used by the setting() helper function.
// ============================================================

namespace App\Models;

// Import Fillable attribute for mass-assignment protection
use Illuminate\Database\Eloquent\Attributes\Fillable;

// Import HasFactory for test/seed factory support
use Illuminate\Database\Eloquent\Factories\HasFactory;

// Import base Eloquent Model
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

// Only 'key' and 'value' are mass-assignable in this simple key-value model
#[Fillable(['key', 'value'])]

/**
 * Class SystemSetting
 *
 * Stores dynamic system configuration as key-value pairs.
 * Settings are managed by admin through the Settings page.
 * The global setting() helper function delegates to this model.
 *
 * @property int    $id    Auto-incrementing primary key
 * @property string $key   Unique setting identifier (e.g., 'daily_visitor_cap')
 * @property string $value The stored value as a string (cast as needed at call site)
 */
class SystemSetting extends Model
{
    // Enable factory support for tests
    use HasFactory;

    /** @var array<string, mixed|null> Request-lifetime cache; cleared whenever a key is written. */
    private static array $memo = [];

    private static bool $loadedAll = false;

    // ──────────────────────────────────────────────────────────
    // STATIC METHODS
    // ──────────────────────────────────────────────────────────

    /**
     * Retrieve a setting value by its key from the database.
     * Returns $default if no matching setting is found.
     * Loaded once per HTTP request so changes made in Utilities/Settings
     * take effect immediately across both admin and guest portals.
     *
     * @param  string $key     The setting key to look up (e.g., 'daily_visitor_cap')
     * @param  mixed  $default Fallback value if the key doesn't exist in the database
     * @return mixed           The stored setting value, or the default
     */
    public static function get(string $key, $default = null): mixed
    {
        if (! self::$loadedAll) {
            try {
                self::$memo = static::query()->pluck('value', 'key')->all();
                self::$loadedAll = true;
            } catch (\Throwable) {
                return $default;
            }
        }

        if (array_key_exists($key, self::$memo) && self::$memo[$key] !== null) {
            return self::$memo[$key];
        }

        return $default;
    }

    /**
     * Create or update a setting by its key.
     * If the key already exists, update its value. If not, create a new row.
     * Used by the Settings/Utilities admin pages to persist changes.
     *
     * @param  string $key   The setting key to create or update
     * @param  mixed  $value The new value to store (will be cast to string in DB)
     * @return static        The resulting SystemSetting model instance
     */
    public static function set(string $key, $value): self
    {
        $setting = static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
        self::$memo[$key] = $setting->value;
        Cache::forget('system_setting:'.$key);

        return $setting;
    }

    /** Drop the in-memory settings cache (tests / long-running workers after bulk writes). */
    public static function clearMemo(): void
    {
        self::$memo = [];
        self::$loadedAll = false;
    }

    /**
     * Validation rules for a submitted settings[...] array. Known keys get their
     * own type and range; any other key must be a short plain value.
     */
    public static function validationRules(): array
    {
        $flag = 'nullable|in:0,1';

        return [
            'settings'                         => 'required|array|max:100',
            'settings.*'                       => ['nullable', function ($attribute, $value, $fail) {
                $key = substr($attribute, strlen('settings.'));
                if (! preg_match('/^[a-z0-9_]{1,64}$/', $key)) {
                    $fail('That setting name is not allowed.');
                } elseif (is_array($value)) {
                    $fail('Each setting must be a single value.');
                } elseif (mb_strlen((string) $value) > 5000) {
                    $fail('A setting can be at most 5000 characters.');
                }
            }],
            'settings.resort_name'             => 'nullable|string|max:120',
            'settings.resort_address'          => 'nullable|string|max:255',
            'settings.contact_phone'           => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'settings.contact_email'           => 'nullable|email|max:120',
            'settings.ui_locale'               => 'nullable|string|max:10',
            'settings.check_in_time'           => 'nullable|date_format:H:i',
            'settings.check_out_time'          => 'nullable|date_format:H:i',
            'settings.precheckin_links'        => $flag,
            'settings.precheckin_required'     => $flag,
            'settings.precheckin_days'         => 'nullable|integer|min:0|max:30',
            'settings.access_instructions'     => 'nullable|string|max:2000',
            'settings.request_urgent_min'      => 'nullable|integer|min:1|max:10080',
            'settings.request_high_min'        => 'nullable|integer|min:1|max:10080',
            'settings.request_medium_min'      => 'nullable|integer|min:1|max:10080',
            'settings.request_low_min'         => 'nullable|integer|min:1|max:10080',
            'settings.hold_minutes'            => 'nullable|integer|min:0|max:10080',
            'settings.auto_expiration_enabled' => $flag,
            'settings.booking_payment_deadline_minutes' => 'nullable|integer|min:0|max:10080',
            'settings.extension_payment_deadline_minutes' => 'nullable|integer|min:0|max:10080',
            'settings.extension_approval_deadline_minutes' => 'nullable|integer|min:0|max:10080',
            'settings.temporary_hold_minutes'  => 'nullable|integer|min:0|max:10080',
            'settings.expiration_reminder_minutes' => 'nullable|integer|min:0|max:1440',
            'settings.expiration_final_reminder_minutes' => 'nullable|integer|min:0|max:1440',
            'settings.expiration_grace_minutes'=> 'nullable|integer|min:0|max:120',
            'settings.noshow_grace_minutes'    => 'nullable|integer|min:0|max:1440',
            'settings.hourly_stays_enabled'    => $flag,
            'settings.min_nights'              => 'nullable|integer|min:1|max:365',
            'settings.down_payment_required'   => $flag,
            'settings.down_payment_percent'    => 'nullable|numeric|min:0|max:100',
            'settings.down_payment_policy_title' => 'nullable|string|max:120',
            'settings.down_payment_policy_notice' => 'nullable|string|max:1000',
            'settings.down_payment_balance_rule' => 'nullable|string|max:500',
            'settings.down_payment_policy_rules' => 'nullable|string|max:5000',
            'settings.child_free_max_age'      => 'nullable|integer|min:0|max:17',
            'settings.cancellation_cutoff_days'=> 'nullable|integer|min:1|max:30',
            'settings.data_retention_months'   => 'nullable|integer|min:1|max:120',
            'settings.guest_data_export'       => $flag,
            'settings.notify_new_booking'      => $flag,
            'settings.notify_payment_proof'    => $flag,
            'settings.daily_visitor_cap'       => 'nullable|integer|min:1|max:10000',
            'settings.opening_time'            => 'nullable|date_format:H:i',
            'settings.closing_time'            => 'nullable|date_format:H:i',
            'settings.public_hotline'          => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'settings.full_refund_hours'       => 'nullable|integer|min:1|max:720',
            'settings.late_refund_hours'       => 'nullable|integer|min:0|max:719',
            'settings.late_cancellation_refund_percent' => 'nullable|integer|min:0|max:100',
            'settings.same_day_cancellation_refund'     => 'nullable|integer|min:0|max:100',
            'settings.cancellation_policy_note' => 'nullable|string|max:2000',
            'settings.resort_policies'         => 'nullable|string|max:5000',
            'settings.terms_bookings_rules'    => 'nullable|string|max:5000',
            'settings.terms_payments_rules'    => 'nullable|string|max:5000',
            'settings.terms_cancellation_rules'=> 'nullable|string|max:5000',
            'settings.terms_privacy_rules'     => 'nullable|string|max:5000',
            'settings.terms_extra'             => 'nullable|string|max:5000',
            'settings.extension_enabled'       => $flag,
            'settings.min_extension_nights'    => 'nullable|integer|min:1|max:30',
            'settings.max_extension_nights'    => 'nullable|integer|min:1|max:30',
            'settings.extension_deadline_hours'=> 'nullable|integer|min:0|max:720',
            'settings.extension_requires_approval' => $flag,
            'settings.extension_allow_same_day'=> $flag,
            'settings.extension_allow_pending_payment' => $flag,
            'settings.extension_allow_partial' => $flag,
            'settings.schedule_requests_enabled' => $flag,
            'settings.earliest_check_in_time'  => 'nullable|date_format:H:i',
            'settings.latest_check_out_time'   => 'nullable|date_format:H:i',
            'settings.early_check_in_hourly_rate' => 'nullable|numeric|min:0|max:100000',
            'settings.late_check_out_hourly_rate' => 'nullable|numeric|min:0|max:100000',
            'settings.schedule_min_chargeable_hours' => 'nullable|numeric|min:0.5|max:12',
            'settings.schedule_max_extra_hours' => 'nullable|numeric|min:1|max:16',
            'settings.schedule_prep_hours'     => 'nullable|numeric|min:0|max:12',
            'settings.schedule_deadline_hours' => 'nullable|integer|min:0|max:720',
            'settings.schedule_requires_approval' => $flag,
            'settings.schedule_allow_pending_payment' => $flag,
            'settings.about_story'             => 'nullable|string|max:3000',
            'settings.about_vision'            => 'nullable|string|max:3000',
            'settings.about_mission'           => 'nullable|string|max:3000',
            'settings.exclusive_title'         => 'nullable|string|max:120',
            'settings.exclusive_description'   => 'nullable|string|max:3000',
            'settings.exclusive_information'   => 'nullable|string|max:3000',
            'settings.exclusive_nightly_rate'  => 'nullable|numeric|min:0|max:10000000',
            'settings.exclusive_occasions'     => 'nullable|string|max:3000',
            'settings.stripe_key'              => 'nullable|string|max:255',
            'settings.stripe_secret'           => 'nullable|string|max:255',
            'settings.stripe_webhook_secret'   => 'nullable|string|max:255',
        ];
    }

    public static function validationMessages(): array
    {
        return [
            'settings.contact_phone.regex'         => 'Enter a valid contact number.',
            'settings.check_in_time.date_format'   => 'Enter check-in time in 24-hour format (HH:MM).',
            'settings.check_out_time.date_format'  => 'Enter check-out time in 24-hour format (HH:MM).',
            'settings.down_payment_percent.max'    => 'Down payment can be at most 100%.',
            'settings.opening_time.date_format'    => 'Enter opening time in 24-hour format (HH:MM).',
            'settings.closing_time.date_format'    => 'Enter closing time in 24-hour format (HH:MM).',
            'settings.public_hotline.regex'        => 'Enter a valid hotline number.',
        ];
    }
}
