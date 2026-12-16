<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CancellationRequest extends Model
{
    public const PENDING = 'pending_review';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    protected $fillable = [
        'booking_id', 'requested_by', 'decided_by', 'status', 'reason',
        'decision_reason', 'payout_details', 'settlement_centavos', 'decided_at',
    ];

    protected $hidden = ['payout_details'];

    protected function casts(): array
    {
        return ['payout_details' => 'encrypted:array', 'decided_at' => 'datetime', 'settlement_centavos' => 'integer'];
    }

    public function payload(): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'status' => $this->status,
            'requested_at' => $this->created_at->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_reason' => $this->decision_reason,
        ];
    }
}
