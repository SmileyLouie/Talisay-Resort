<?php

// ============================================================
// AuditLog.php — Model for the 'audit_logs' Table
// ============================================================
// Records a history of important administrative actions taken in the system.
// Examples: payment_approved, booking_status_changed, user_login, review_approved.
// Used for accountability, security auditing, and debugging.
// ============================================================

namespace App\Models;

// Import Fillable attribute for declaring mass-assignable columns
use Illuminate\Database\Eloquent\Attributes\Fillable;

// Import HasFactory for test/seed factory support
use Illuminate\Database\Eloquent\Factories\HasFactory;

// Import base Eloquent Model class
use Illuminate\Database\Eloquent\Model;

// Declare which columns are safely mass-assignable
#[Fillable([
    'user_id',    // FK — the admin or staff member who performed the action
    'action',     // A descriptive action string (e.g., 'payment_approved', 'user_login')
    'model_type', // PHP class name of the model that was modified (e.g., 'App\Models\Payment')
    'model_id',   // The primary key (ID) of the model instance that was modified
    'old_values', // JSON snapshot of the data BEFORE the change
    'new_values', // JSON snapshot of the data AFTER the change
])]

/**
 * Class AuditLog
 *
 * Tracks administrative actions for accountability and security auditing.
 * Every significant change (payment approvals, booking updates, etc.)
 * should create an audit log entry using AuditLog::log().
 *
 * @property int         $id          Auto-incrementing primary key
 * @property int|null    $user_id     FK — who performed the action (null for system actions)
 * @property string      $action      Description of the action taken
 * @property string|null $model_type  PHP class name of the affected model
 * @property int|null    $model_id    ID of the affected model instance
 * @property array|null  $old_values  Previous state of the modified data
 * @property array|null  $new_values  New state after the modification
 */
class AuditLog extends Model
{
    // Enable factory support for test data generation
    use HasFactory;

    /**
     * Define type casts for automatic data transformation.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Cast old_values from JSON string to PHP array
            // Allows: $log->old_values['status'] to read the previous value
            'old_values' => 'array',

            // Cast new_values from JSON string to PHP array
            // Allows: $log->new_values['status'] to read the new value
            'new_values' => 'array',
        ];
    }

    // ──────────────────────────────────────────────────────────
    // RELATIONSHIPS
    // ──────────────────────────────────────────────────────────

    /**
     * The user who performed the logged action (many-to-one).
     * Foreign key: audit_logs.user_id → users.id
     * Can be null for system-generated actions.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        // Each audit log entry belongs to the user who performed the action
        return $this->belongsTo(User::class)->withTrashed();
    }

    // ──────────────────────────────────────────────────────────
    // STATIC HELPERS
    // ──────────────────────────────────────────────────────────

    /**
     * Create a new audit log entry for an action.
     * This is the main entry point for recording audit trails throughout the app.
     * Call this after any significant admin/staff action.
     *
     * Usage examples:
     *   AuditLog::log('payment_approved', $payment, ['status' => 'pending'], ['status' => 'success']);
     *   AuditLog::log('user_login');
     *
     * @param  string       $action Action string describing what happened
     * @param  Model|null   $model  The Eloquent model instance that was changed (optional)
     * @param  array|null   $old    Snapshot of old/before values (optional)
     * @param  array|null   $new    Snapshot of new/after values (optional)
     * @return static               The newly created AuditLog instance
     */
    public static function log(string $action, ?Model $model = null, ?array $old = null, ?array $new = null): self
    {
        // Create a new audit log row in the database
        return static::create([
            // Record which user performed this action using the current auth session
            // auth()->id() returns null if no user is logged in (e.g., system jobs)
            'user_id'    => auth()->id(),

            // Store the descriptive action name for filtering and display
            'action'     => $action,

            // Get the fully-qualified class name of the affected model
            // get_class($model) returns e.g. 'App\Models\Payment'
            // null if no specific model is associated
            'model_type' => $model ? get_class($model) : null,

            // Get the primary key value of the affected model instance
            // getKey() returns the value of the primary key column (usually 'id')
            // The ?-> null-safe operator prevents error if $model is null
            'model_id'   => $model?->getKey(),

            // Store the old values array (JSON-encoded by the 'array' cast on read)
            'old_values' => $old,

            // Store the new values array (JSON-encoded by the 'array' cast on read)
            'new_values' => $new,
        ]);
    }

    /**
     * Category definitions for filtering and display in the Admin Activity History.
     *
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            'bookings'    => 'Bookings',
            'payments'    => 'Payments',
            'units'       => 'Rooms & Cottages',
            'activities'  => 'Activities',
            'users'       => 'Users & Staff',
            'settings'    => 'Settings & Maintenance',
            'reviews'     => 'Reviews & Media',
        ];
    }

    /**
     * Resolve the high-level category key for this audit log entry.
     */
    public function categoryKey(): string
    {
        $action = strtolower((string) $this->action);
        $model  = class_basename((string) ($this->model_type ?? ''));

        if (str_contains($action, 'payment') || str_contains($action, 'cash') || str_contains($action, 'refund') || str_contains($action, 'xendit') || $model === 'Payment') {
            return 'payments';
        }
        if (str_contains($action, 'booking') || str_contains($action, 'hold') || str_contains($action, 'arrival') || $model === 'Booking' || $model === 'BookingExtension' || $model === 'BookingScheduleRequest') {
            return 'bookings';
        }
        if (str_contains($action, 'accommodation') || $model === 'AccommodationUnit') {
            return 'units';
        }
        if (str_contains($action, 'activity') || $model === 'ResortActivity') {
            return 'activities';
        }
        if (in_array($action, ['user_login', 'user_logout', 'user_registered', 'password_changed', 'contact_details_changed'], true)) {
            return 'auth';
        }
        if (str_starts_with($action, 'user_') || str_contains($action, 'staff') || str_contains($action, 'permission') || $model === 'User') {
            return 'users';
        }
        if (str_contains($action, 'review') || str_contains($action, 'gallery') || str_contains($action, 'tour_asset') || in_array($model, ['Review', 'GalleryPhoto', 'TourAsset'], true)) {
            return 'reviews';
        }

        return 'settings';
    }

    /**
     * Human-readable category label.
     */
    public function categoryLabel(): string
    {
        return static::categories()[$this->categoryKey()] ?? 'Settings & Maintenance';
    }

    /**
     * Human-readable action title.
     */
    public function actionLabel(): string
    {
        $map = [
            'booking_status_changed'            => 'Booking status updated',
            'booking_updated_by_staff'          => 'Booking updated by staff',
            'booking_created_by_tourist'        => 'Booking created by guest',
            'booking_rescheduled_by_tourist'    => 'Booking rescheduled by guest',
            'booking_modified_by_tourist'       => 'Booking modified by guest',
            'booking_cancelled'                 => 'Booking cancelled',
            'booking_removed'                   => 'Booking deleted',
            'manual_booking_created'            => 'Manual booking created',
            'exclusive_booking_created'         => 'Exclusive booking created',
            'exclusive_booking_updated'         => 'Exclusive booking updated',
            'special_resort_booking_requested'  => 'Exclusive booking requested',
            'special_resort_booking_approved'   => 'Exclusive booking approved',
            'special_resort_booking_rejected'   => 'Exclusive booking declined',
            'booking_extension_requested'       => 'Stay extension requested',
            'booking_extension_approved'        => 'Stay extension approved',
            'booking_extension_rejected'        => 'Stay extension declined',
            'booking_extension_confirmed'       => 'Stay extension confirmed',
            'booking_schedule_requested'        => 'Reschedule requested',
            'booking_schedule_approved'         => 'Reschedule approved',
            'booking_schedule_rejected'         => 'Reschedule declined',
            'booking_schedule_confirmed'        => 'Reschedule confirmed',
            'payment_approved'                  => 'Payment approved',
            'payment_rejected'                  => 'Payment declined',
            'payment_refunded'                  => 'Payment refunded',
            'payment_balance_collected'         => 'Balance payment collected',
            'cash_payment_received'             => 'Cash payment recorded',
            'xendit_payment_confirmed'          => 'Xendit payment confirmed',
            'accommodation_unit_created'        => 'Room / Cottage added',
            'accommodation_unit_updated'        => 'Room / Cottage updated',
            'accommodation_unit_deleted'        => 'Room / Cottage deleted',
            'accommodation_unit_status_updated' => 'Room / Cottage status changed',
            'activity_created'                  => 'Activity added',
            'activity_updated'                  => 'Activity updated',
            'activity_removed'                  => 'Activity deleted',
            'activity_status_updated'           => 'Activity status changed',
            'file_maintenance_created'          => 'Maintenance record added',
            'file_maintenance_updated'          => 'Maintenance record updated',
            'file_maintenance_removed'          => 'Maintenance record deleted',
            'settings_updated'                  => 'System settings updated',
            'chatbot_settings_updated'          => 'Chatbot settings updated',
            'chatbot_intent_created'            => 'Chatbot intent added',
            'chatbot_intent_updated'            => 'Chatbot intent updated',
            'chatbot_intent_deleted'            => 'Chatbot intent deleted',
            'tax_configuration_updated'         => 'VAT / Tax settings updated',
            'user_created'                      => 'User account created',
            'user_updated'                      => 'User account updated',
            'user_deleted'                      => 'User account deleted',
            'user_restored'                     => 'User account restored',
            'user_status_updated'               => 'User status changed',
            'user_password_reset'               => 'User password reset',
            'user_login'                        => 'Signed in',
            'user_logout'                       => 'Signed out',
            'user_registered'                   => 'Account registered',
            'review_approved'                   => 'Review approved',
            'review_comment_blocked'            => 'Review comment hidden',
            'review_comment_unblocked'          => 'Review comment restored',
            'gallery_photo_uploaded'            => 'Gallery photo uploaded',
            'gallery_photo_updated'             => 'Gallery photo updated',
            'gallery_photo_removed'             => 'Gallery photo deleted',
            'tour_asset_uploaded'               => '360° tour asset uploaded',
            'tour_asset_updated'                => '360° tour asset updated',
            'tour_asset_deleted'                => '360° tour asset deleted',
        ];

        $action = (string) $this->action;
        if (isset($map[$action])) {
            return $map[$action];
        }

        return ucfirst(str_replace('_', ' ', $action));
    }

    /**
     * Short target label extracted from stored snapshots or model metadata.
     */
    public function targetSummary(): string
    {
        $new = is_array($this->new_values) ? $this->new_values : [];
        $old = is_array($this->old_values) ? $this->old_values : [];
        $merged = $new + $old;

        foreach (['reference_no', 'unit_number', 'title', 'name', 'label', 'code', 'email'] as $key) {
            if (! empty($merged[$key]) && is_scalar($merged[$key])) {
                return (string) $merged[$key];
            }
        }

        if (! empty($merged['section']) && is_scalar($merged['section'])) {
            return ucfirst((string) $merged['section']).($this->model_id ? ' #'.$this->model_id : '');
        }

        if ($this->model_type) {
            $base = preg_replace('/(?<!^)([A-Z])/', ' $1', class_basename($this->model_type));
            return trim($base.($this->model_id ? ' #'.$this->model_id : ''));
        }

        return 'System';
    }

    /**
     * Compute a flat list of changed fields between old_values and new_values.
     *
     * @return array<int, array{field: string, before: string, after: string}>
     */
    public function changedFields(): array
    {
        $old = is_array($this->old_values) ? $this->old_values : [];
        $new = is_array($this->new_values) ? $this->new_values : [];
        $skip = ['updated_at', 'created_at', 'deleted_at', 'password', 'remember_token'];
        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
        $changes = [];

        foreach ($keys as $key) {
            if (in_array((string) $key, $skip, true)) {
                continue;
            }
            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $before = $hasOld ? $this->formatAuditValue($old[$key]) : '—';
            $after  = $hasNew ? $this->formatAuditValue($new[$key]) : '—';

            if ($hasOld && $hasNew && $before === $after) {
                continue;
            }

            $changes[] = [
                'field'  => ucfirst(str_replace('_', ' ', (string) $key)),
                'before' => $before,
                'after'  => $after,
            ];
        }

        return $changes;
    }

    /**
     * Concise one-line summary of the change for the history table.
     */
    public function changeSummary(): string
    {
        $changes = $this->changedFields();
        if (empty($changes)) {
            return 'Recorded with no field diff.';
        }

        $parts = [];
        foreach (array_slice($changes, 0, 2) as $change) {
            if ($change['before'] !== '—' && $change['after'] !== '—') {
                $parts[] = $change['field'].': '.$this->truncateAuditValue($change['before']).' → '.$this->truncateAuditValue($change['after']);
            } elseif ($change['after'] !== '—') {
                $parts[] = $change['field'].': '.$this->truncateAuditValue($change['after']);
            } else {
                $parts[] = 'Removed '.$change['field'].': '.$this->truncateAuditValue($change['before']);
            }
        }

        $extra = count($changes) - count($parts);
        if ($extra > 0) {
            $parts[] = '+'.$extra.' more';
        }

        return implode(' · ', $parts);
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return $encoded !== false ? $encoded : '[]';
        }

        return (string) $value;
    }

    private function truncateAuditValue(string $text, int $limit = 34): string
    {
        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit - 1).'…' : $text;
    }

    /**
     * Scope: filter audit logs by high-level category key.
     */
    public function scopeInCategory($query, string $category)
    {
        return match ($category) {
            'payments' => $query->where(function ($q) {
                $q->where('action', 'like', '%payment%')
                  ->orWhere('action', 'like', '%cash%')
                  ->orWhere('action', 'like', '%refund%')
                  ->orWhere('action', 'like', '%xendit%')
                  ->orWhere('model_type', 'like', '%Payment');
            }),
            'bookings' => $query->where(function ($q) {
                $q->where('action', 'like', '%booking%')
                  ->orWhere('action', 'like', '%hold%')
                  ->orWhere('action', 'like', '%arrival%')
                  ->orWhere('model_type', 'like', '%Booking%');
            }),
            'units' => $query->where(function ($q) {
                $q->where('action', 'like', '%accommodation%')
                  ->orWhere('model_type', 'like', '%AccommodationUnit');
            }),
            'activities' => $query->where(function ($q) {
                $q->where('action', 'like', '%activity%')
                  ->orWhere('model_type', 'like', '%ResortActivity');
            }),
            'auth' => $query->whereIn('action', ['user_login', 'user_logout', 'user_registered', 'password_changed', 'contact_details_changed']),
            'users' => $query->where(function ($q) {
                $q->where('action', 'like', 'user_%')
                  ->orWhere('action', 'like', '%staff%')
                  ->orWhere('action', 'like', '%permission%');
            })->whereNotIn('action', ['user_login', 'user_logout', 'user_registered']),
            'reviews' => $query->where(function ($q) {
                $q->where('action', 'like', '%review%')
                  ->orWhere('action', 'like', '%gallery%')
                  ->orWhere('action', 'like', '%tour_asset%');
            }),
            'settings' => $query->where(function ($q) {
                $q->where('action', 'like', '%setting%')
                  ->orWhere('action', 'like', '%maintenance%')
                  ->orWhere('action', 'like', '%chatbot%')
                  ->orWhere('action', 'like', '%tax%');
            }),
            default => $query,
        };
    }
}
