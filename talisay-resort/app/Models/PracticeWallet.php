<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['number', 'name', 'pin_hash', 'balance'])]
#[Hidden(['pin_hash'])]

class PracticeWallet extends Model
{
    protected function casts(): array
    {
        return ['balance' => 'decimal:2'];
    }
}
