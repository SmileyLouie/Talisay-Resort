<?php

// ============================================================
// NotificationModel.php — Model for the 'notifications_table' Table
// ============================================================
// Stores in-app notifications for users (admins, staff, and tourists).
// Types: booking, payment, review, system.
// Supports read/unread state with a read_at timestamp.
// Named 'NotificationModel' to avoid conflict with Laravel's built-in
// Notification facade and Notifiable trait.
// ============================================================

namespace App\Models;

// Import Fillable attribute for mass-assignment protection
use Illuminate\Database\Eloquent\Attributes\Fillable;

// Import HasFactory for test/seed factory support
use Illuminate\Database\Eloquent\Factories\HasFactory;

// Import base Eloquent Model
use Illuminate\Database\Eloquent\Model;

// Declare mass-assignable columns for this model
#[Fillable([
    'user_id', // FK — the user who should receive this notification
    'type',    // Category: 'booking'|'payment'|'review'|'system'
    'title',   // Short notification headline (e.g., 'New Booking Received')
    'message', // Full notification body text
    'data',    // JSON blob for extra data (e.g., booking_id, payment_id for deep links)
    'read_at', // Timestamp when the user read/dismissed this notification (null = unread)
])]

/**
 * Class NotificationModel
 *
 * Represents an in-app notification delivered to a specific user.
 * Used by the navbar notification bell and mobile app push notifications.
 *
 * @property int          $id       Auto-incrementing primary key
 * @property int          $user_id  FK — the recipient user
 * @property string       $type     Notification category/type
 * @property string       $title    Short headline text
 * @property string       $message  Full message body
 * @property array|null   $data     Extra structured data (links, IDs, etc.)
 * @property \Carbon\Carbon|null $read_at Timestamp when marked as read
 */
class NotificationModel extends Model
{
    // Enable factory support for generating test notifications
    use HasFactory;

    /**
     * Override the default table name.
     * Laravel would guess 'notification_models', but the actual table is 'notifications_table'.
     *
     * @var string
     */
    protected $table = 'notifications_table';

    /**
     * Define type casts for automatic data transformation.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Cast data JSON string to PHP array
            // Allows: $notif->data['booking_id'] to access linked booking
            'data'    => 'array',

            // Cast read_at to a Carbon datetime object
            // Allows: $notif->read_at->diffForHumans() to show relative time
            'read_at' => 'datetime',
        ];
    }

    // ──────────────────────────────────────────────────────────
    // RELATIONSHIPS
    // ──────────────────────────────────────────────────────────

    /**
     * The user who receives this notification (many-to-one).
     * Foreign key: notifications_table.user_id → users.id
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        // Each notification belongs to exactly one recipient user
        return $this->belongsTo(User::class);
    }

    // ──────────────────────────────────────────────────────────
    // INSTANCE METHODS
    // ──────────────────────────────────────────────────────────

    /**
     * Check whether this notification has been read by the user.
     * A notification is considered read if read_at is not null.
     *
     * @return bool True if the notification has been read
     */
    public function isRead(): bool
    {
        // If read_at has a value (not null), the notification has been read
        return $this->read_at !== null;
    }

    /**
     * Mark this notification as read by setting the read_at timestamp.
     * Only updates if the notification hasn't been read yet (idempotent).
     *
     * @return void
     */
    public function markAsRead(): void
    {
        // Only update if read_at is currently null (not yet read)
        // This prevents unnecessary database writes for already-read notifications
        if (is_null($this->read_at)) {
            // Set read_at to the current timestamp to mark it as read
            $this->update(['read_at' => now()]);
        }
    }

    /**
     * Deep-link for the notification bell: open the related booking, payment, or review screen.
     */
    public function actionUrl(?User $viewer = null): ?string
    {
        $viewer = $viewer ?? auth()->user() ?? $this->user;
        if (! $viewer) {
            return null;
        }

        $data = is_array($this->data) ? $this->data : [];
        $reference = trim((string) ($data['reference_no'] ?? ''));
        $bookingId = (int) ($data['booking_id'] ?? 0);
        $paymentId = (int) ($data['payment_id'] ?? 0);
        $reviewId = (int) ($data['review_id'] ?? 0);
        $extensionId = (int) ($data['extension_id'] ?? 0);
        $scheduleId = (int) ($data['schedule_request_id'] ?? 0);
        $housekeepingTaskId = (int) ($data['task_id'] ?? 0);
        $housekeepingRequestId = (int) ($data['request_id'] ?? 0);
        $unitId = (int) ($data['unit_id'] ?? 0);

        if ($viewer->isAdmin() || $viewer->isStaff()) {
            if (($housekeepingTaskId > 0 || $housekeepingRequestId > 0 || ($data['type'] ?? null) === 'housekeeping')
                && ($viewer->isAdmin() || $viewer->hasPermission('housekeeping', 'view'))) {
                return route('housekeeping.index', array_filter([
                    'tab' => $housekeepingTaskId > 0 ? 'tasks' : 'requests',
                    'task' => $housekeepingTaskId ?: null,
                    'request' => $housekeepingRequestId ?: null,
                    'unit' => $unitId ?: null,
                ]));
            }

            if ($paymentId > 0 && ($viewer->isAdmin() || $viewer->hasPermission('payments', 'view'))) {
                return route('payments.show', $paymentId);
            }

            if ($extensionId > 0 && ($viewer->isAdmin() || $viewer->hasPermission('bookings', 'view'))) {
                return route('bookings.index', array_filter([
                    'focus' => 'extensions',
                    'search' => $reference !== '' ? $reference : null,
                ]));
            }

            if ($scheduleId > 0 && ($viewer->isAdmin() || $viewer->hasPermission('bookings', 'view'))) {
                return route('bookings.index', array_filter([
                    'focus' => 'schedule',
                    'search' => $reference !== '' ? $reference : null,
                ]));
            }

            if ($reviewId > 0 && ($viewer->isAdmin() || $viewer->hasPermission('reviews', 'view'))) {
                return route('reviews.index');
            }

            if (($bookingId > 0 || $reference !== '') && ($viewer->isAdmin() || $viewer->hasPermission('bookings', 'view'))) {
                if ($reference === '' && $bookingId > 0) {
                    $reference = (string) (Booking::whereKey($bookingId)->value('reference_no') ?? '');
                }

                return route('bookings.index', array_filter([
                    'search' => $reference !== '' ? $reference : null,
                ]));
            }

            return match ($this->type) {
                'booking' => ($viewer->isAdmin() || $viewer->hasPermission('bookings', 'view')) ? route('bookings.index') : null,
                'payment' => ($viewer->isAdmin() || $viewer->hasPermission('payments', 'view')) ? route('payments.index') : null,
                'review' => ($viewer->isAdmin() || $viewer->hasPermission('reviews', 'view')) ? route('reviews.index') : null,
                default => null,
            };
        }

        if ($viewer->isTourist()) {
            if ($paymentId > 0) {
                return route('tourist.payments.checkout', $paymentId);
            }
            if ($reviewId > 0 || $this->type === 'review') {
                return route('tourist.reviews');
            }
            if ($bookingId > 0 || $reference !== '' || $this->type === 'booking' || $this->type === 'payment') {
                return route('tourist.bookings');
            }
        }

        return null;
    }

    /** Shape used by the admin/guest notification bell and pulse endpoint. */
    public function toBellItem(?User $viewer = null): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'time' => optional($this->created_at)->diffForHumans(),
            'read' => $this->read_at !== null,
            'payment_id' => data_get($this->data, 'payment_id'),
            'url' => $this->actionUrl($viewer),
        ];
    }

    // ──────────────────────────────────────────────────────────
    // STATIC DISPATCH HELPERS
    // ──────────────────────────────────────────────────────────

    /**
     * Send an in-app notification to a specific user.
     */
    public static function notifyUser($userId, string $type, string $title, string $message, ?array $data = null): ?self
    {
        if (!$userId) return null;
        $row = self::create([
            'user_id' => $userId,
            'type'    => $type,
            'title'   => $title,
            'message' => $message,
            'data'    => $data,
        ]);
        \App\Support\Realtime::bumpNotifications();

        return $row;
    }

    /**
     * Send an in-app notification to all Admin and Staff users.
     */
    public static function notifyAdminsAndStaff(string $type, string $title, string $message, ?array $data = null): void
    {
        $users = User::whereIn('role', ['admin', 'staff'])->where('is_active', true)->get();
        foreach ($users as $user) {
            self::create([
                'user_id' => $user->id,
                'type'    => $type,
                'title'   => $title,
                'message' => $message,
                'data'    => $data,
            ]);
        }
        if ($users->isNotEmpty()) {
            \App\Support\Realtime::bumpNotifications();
        }
    }

    /** Notify Admin and Staff only when the matching Notifications setting is on. */
    public static function notifyAdminsAndStaffIf(bool $enabled, string $type, string $title, string $message, ?array $data = null): void
    {
        if ($enabled) {
            self::notifyAdminsAndStaff($type, $title, $message, $data);
        }
    }

    /**
     * Send an in-app notification to all Admin users only.
     */
    public static function notifyAdminsOnly(string $type, string $title, string $message, ?array $data = null): void
    {
        $users = User::where('role', 'admin')->where('is_active', true)->get();
        foreach ($users as $user) {
            self::create([
                'user_id' => $user->id,
                'type'    => $type,
                'title'   => $title,
                'message' => $message,
                'data'    => $data,
            ]);
        }
        if ($users->isNotEmpty()) {
            \App\Support\Realtime::bumpNotifications();
        }
    }
}
