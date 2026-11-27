<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CashFlowEntry extends Model
{
    use HasFactory;

    public const DIRECTION_IN = 'inflow';
    public const DIRECTION_OUT = 'outflow';

    protected $fillable = [
        'reference_no',
        'entry_date',
        'direction',
        'category',
        'description',
        'amount',
        'payment_method',
        'source_type',
        'source_id',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'entry_date' => 'date',
        ];
    }

    public static function generateReference(): string
    {
        do {
            $ref = 'CF-'.Str::upper(Str::random(8));
        } while (static::where('reference_no', $ref)->exists());

        return $ref;
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isInflow(): bool
    {
        return $this->direction === self::DIRECTION_IN;
    }
}
