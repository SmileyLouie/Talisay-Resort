<?php

namespace App\Models;

use App\Support\ResortPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RefundRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_REJECTED = 'rejected';

    public const TRIGGER_CANCELLATION = 'cancellation';
    public const TRIGGER_DOWNGRADE = 'downgrade';
    public const TRIGGER_OVERPAYMENT = 'overpayment';
    public const TRIGGER_FORCE_MAJEURE = 'force_majeure';
    public const TRIGGER_MANUAL = 'manual';

    protected $fillable = [
        'reference_no',
        'booking_id',
        'payment_id',
        'user_id',
        'customer_name',
        'original_amount_paid',
        'requested_amount',
        'approved_amount',
        'requested_at',
        'completed_at',
        'trigger_type',
        'paid_amount',
        'policy_percent',
        'processing_fee',
        'refund_amount',
        'kept_amount',
        'refund_method',
        'recipient_name',
        'recipient_account',
        'status',
        'is_force_majeure_override',
        'reason',
        'admin_notes',
        'payout_reference',
        'payout_proof_path',
        'processed_by',
        'approved_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'paid_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'completed_at' => 'datetime',
            'policy_percent' => 'integer',
            'processing_fee' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'kept_amount' => 'decimal:2',
            'is_force_majeure_override' => 'boolean',
            'approved_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $table = $model->getTable();
            if (empty($model->reference_no) && Schema::hasColumn($table, 'reference_no')) {
                $model->reference_no = 'RF-' . Str::upper(Str::random(8));
            }
            if (empty($model->customer_name) && Schema::hasColumn($table, 'customer_name')) {
                $model->customer_name = $model->recipient_name
                    ?: ($model->user?->name ?: ($model->booking?->guest_name_manual ?: 'Guest'));
            }
            if ($model->requested_amount === null && Schema::hasColumn($table, 'requested_amount')) {
                $model->requested_amount = (float) ($model->refund_amount ?? 0);
            }
            if ($model->original_amount_paid === null && Schema::hasColumn($table, 'original_amount_paid')) {
                $model->original_amount_paid = (float) ($model->paid_amount ?? 0);
            }
            if (empty($model->requested_at) && Schema::hasColumn($table, 'requested_at')) {
                $model->requested_at = now();
            }
        });
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('refund_requests');
        } catch (\Throwable) {
            return false;
        }
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function proofUrl(): ?string
    {
        if (! $this->payout_proof_path) {
            return null;
        }

        return '/storage/'.ltrim((string) $this->payout_proof_path, '/');
    }

    public function methodLabel(): string
    {
        $catalog = ResortPolicy::refundMethodCatalog();

        return $catalog[$this->refund_method] ?? ucfirst(str_replace('_', ' ', (string) $this->refund_method));
    }

    public function financialPayload(): array
    {
        $eligible = \App\Services\Pricing\BookingFinancials::centavos($this->refund_amount);
        $approved = $this->approved_amount === null
            ? ($this->approved_at && in_array($this->status, [self::STATUS_APPROVED, self::STATUS_PROCESSING, self::STATUS_REFUNDED], true) ? $eligible : null)
            : \App\Services\Pricing\BookingFinancials::centavos($this->approved_amount);
        $completed = in_array($this->status, [self::STATUS_REFUNDED, 'completed'], true) ? ($approved ?? $eligible) : 0;

        return [
            'id' => $this->id,
            'status' => match ($this->status) {
                self::STATUS_PENDING => 'pending_review',
                self::STATUS_REFUNDED => 'completed',
                self::STATUS_REJECTED => 'declined',
                default => $this->status,
            },
            'requested_amount_centavos' => \App\Services\Pricing\BookingFinancials::centavos($this->requested_amount ?? $this->refund_amount),
            'eligible_amount_centavos' => $eligible,
            'approved_amount_centavos' => $approved,
            'refunded_amount_centavos' => $completed,
            'outstanding_amount_centavos' => max(0, $eligible - $completed),
            'decision_reason' => $this->status === self::STATUS_REJECTED ? $this->admin_notes : null,
            'completed_at' => ($this->completed_at ?? $this->refunded_at)?->toIso8601String(),
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'Approved · Ready to Send',
            self::STATUS_REFUNDED => 'Refunded',
            self::STATUS_REJECTED => 'Rejected',
            default => 'Pending Review',
        };
    }

    public function triggerLabel(): string
    {
        return match ($this->trigger_type) {
            self::TRIGGER_DOWNGRADE => 'Room Downgrade',
            self::TRIGGER_OVERPAYMENT => 'Overpayment',
            self::TRIGGER_FORCE_MAJEURE => 'Force Majeure',
            self::TRIGGER_MANUAL => 'Manual Refund',
            default => 'Cancellation',
        };
    }
}
