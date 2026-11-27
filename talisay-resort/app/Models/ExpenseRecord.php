<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ExpenseRecord extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'salaries' => 'Employee Salaries',
        'utilities' => 'Electricity and Water',
        'maintenance' => 'Maintenance',
        'cleaning' => 'Cleaning Supplies',
        'supplies' => 'Resort Supplies',
        'internet' => 'Internet and Communication',
        'refunds' => 'Refunds',
        'other' => 'Other Operating Expenses',
    ];

    protected $fillable = [
        'reference_no',
        'category',
        'description',
        'amount',
        'payment_method',
        'expense_date',
        'status',
        'paid_at',
        'recorded_by',
        'vendor',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public static function generateReference(): string
    {
        do {
            $ref = 'EXP-'.Str::upper(Str::random(8));
        } while (static::where('reference_no', $ref)->exists());

        return $ref;
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }
}
