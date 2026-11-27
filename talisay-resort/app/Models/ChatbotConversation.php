<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'role',
    'session_key',
    'title',
    'title_locked',
    'status',
    'last_message_at',
])]
class ChatbotConversation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'title_locked' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatbotMessage::class, 'conversation_id')->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Public guests and logged-in tourists. */
    public function scopeFromClients($query)
    {
        return $query->whereIn('role', ['guest', 'tourist']);
    }

    public function scopeFromStaff($query)
    {
        return $query->where('role', 'staff');
    }

    public function scopeFromAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    public function scopeOwnedBy($query, ?User $user, ?string $sessionKey = null)
    {
        if ($user) {
            return $query->where('user_id', $user->id);
        }

        return $query->whereNull('user_id')->when(
            $sessionKey,
            fn ($q) => $q->where('session_key', $sessionKey),
            fn ($q) => $q->whereRaw('0 = 1')
        );
    }

    public function preview(): string
    {
        $last = $this->messages()->latest('id')->first();

        return $last ? \Illuminate\Support\Str::limit($last->content, 80) : '';
    }

    public function messageCount(): int
    {
        return (int) $this->messages()->count();
    }
}
