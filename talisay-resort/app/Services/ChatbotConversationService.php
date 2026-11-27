<?php

namespace App\Services;

use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class ChatbotConversationService
{
    public function __construct(private GeminiAIService $gemini)
    {
    }

    public function resolveRole(?User $user, ?string $simulatedRole = null): string
    {
        if ($user && in_array($user->role, ['admin', 'staff'], true) && $simulatedRole
            && in_array($simulatedRole, ['guest', 'tourist', 'staff', 'admin'], true)) {
            return $simulatedRole;
        }

        return $user?->role ?: 'guest';
    }

    public function resolveOrCreate(
        ?User $user,
        string $role,
        ?string $sessionKey,
        ?int $conversationId = null
    ): ChatbotConversation {
        if ($conversationId) {
            $conversation = ChatbotConversation::query()->find($conversationId);
            if ($conversation && $this->canAccess($conversation, $user, $sessionKey, write: true)) {
                return $conversation;
            }
        }

        return ChatbotConversation::create([
            'user_id' => $user?->id,
            'role' => in_array($role, ['guest', 'tourist', 'staff', 'admin'], true) ? $role : 'guest',
            'session_key' => $sessionKey,
            'title' => 'New chat',
            'title_locked' => false,
            'status' => 'active',
            'last_message_at' => now(),
        ]);
    }

    public function appendTurn(
        ChatbotConversation $conversation,
        string $userText,
        string $assistantText,
        ?string $intent = null
    ): ChatbotConversation {
        ChatbotMessage::create([
            'conversation_id' => $conversation->id,
            'sender' => 'user',
            'content' => $userText,
            'intent' => null,
        ]);

        ChatbotMessage::create([
            'conversation_id' => $conversation->id,
            'sender' => 'assistant',
            'content' => $assistantText,
            'intent' => $intent,
        ]);

        $conversation->last_message_at = now();
        $conversation->save();

        $this->generateTitle($conversation->fresh(['messages']));

        return $conversation->fresh(['messages']);
    }

    public function generateTitle(ChatbotConversation $conversation): void
    {
        if ($conversation->title_locked) {
            return;
        }

        $userMessages = $conversation->messages()
            ->where('sender', 'user')
            ->orderBy('id')
            ->get();

        if ($userMessages->isEmpty()) {
            return;
        }

        $first = trim((string) $userMessages->first()->content);
        $heuristic = $this->heuristicTitle($first);

        if ($userMessages->count() === 1 || ! $this->gemini->isConfigured()) {
            if ($conversation->title === 'New chat' || $userMessages->count() === 1) {
                $conversation->title = $heuristic;
                $conversation->save();
            }

            return;
        }

        // Refine after 2–3 user turns when AI is available.
        if ($userMessages->count() >= 2 && $userMessages->count() <= 3) {
            try {
                $snippet = $userMessages->take(3)->pluck('content')->implode("\n");
                $prompt = 'Create a short chat title of 5 to 7 words summarizing this conversation. '
                    .'Return ONLY the title text, no quotes or punctuation fluff.';
                $refined = trim($this->gemini->chat($prompt, $snippet, []));
                $refined = trim(preg_replace('/^["\']+|["\']+$/', '', $refined) ?? '');
                $refined = Str::limit($refined, 80, '');
                if ($refined !== '') {
                    $conversation->title = $refined;
                    $conversation->save();

                    return;
                }
            } catch (\Throwable $e) {
                // Fall through to heuristic.
            }
        }

        if ($conversation->title === 'New chat') {
            $conversation->title = $heuristic;
            $conversation->save();
        }
    }

    private function heuristicTitle(string $text): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?: 'Conversation';
        $title = Str::title(Str::limit($clean, 60, ''));

        return $title !== '' ? $title : 'Conversation';
    }

    public function listForViewer(
        ?User $user,
        ?string $sessionKey = null,
        ?string $q = null,
        int $perPage = 30
    ): LengthAwarePaginator {
        $query = ChatbotConversation::query()
            ->ownedBy($user, $sessionKey)
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($q = trim((string) $q)) {
            $query->where(function ($builder) use ($q) {
                $builder->where('title', 'like', '%'.$q.'%')
                    ->orWhereHas('messages', fn ($m) => $m->where('content', 'like', '%'.$q.'%'));
            });
        }

        return $query->paginate($perPage);
    }

    public function listForAdminHistory(string $group, int $perPage = 15): LengthAwarePaginator
    {
        $query = $group === 'staff'
            ? ChatbotConversation::fromStaff()
            : ChatbotConversation::fromClients();

        return $query->with('user')
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findOwned(
        int $id,
        ?User $user,
        ?string $sessionKey = null,
        bool $allowAdminRead = false
    ): ?ChatbotConversation {
        $conversation = ChatbotConversation::with(['messages', 'user'])->find($id);
        if (! $conversation) {
            return null;
        }

        if ($this->canAccess($conversation, $user, $sessionKey, write: false, allowAdminRead: $allowAdminRead)) {
            return $conversation;
        }

        return null;
    }

    public function rename(ChatbotConversation $conversation, string $title): ChatbotConversation
    {
        $conversation->title = Str::limit(trim($title), 120, '');
        $conversation->title_locked = true;
        $conversation->save();

        return $conversation;
    }

    public function delete(ChatbotConversation $conversation): void
    {
        $conversation->delete();
    }

    public function search(?User $user, ?string $sessionKey, string $q): Collection
    {
        return ChatbotConversation::query()
            ->ownedBy($user, $sessionKey)
            ->where(function ($builder) use ($q) {
                $builder->where('title', 'like', '%'.$q.'%')
                    ->orWhereHas('messages', fn ($m) => $m->where('content', 'like', '%'.$q.'%'));
            })
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();
    }

    public function canAccess(
        ChatbotConversation $conversation,
        ?User $user,
        ?string $sessionKey = null,
        bool $write = false,
        bool $allowAdminRead = false
    ): bool {
        if ($user) {
            if ((int) $conversation->user_id === (int) $user->id) {
                return true;
            }

            if ($allowAdminRead && ! $write && $user->isAdmin()
                && in_array($conversation->role, ['guest', 'tourist', 'staff'], true)) {
                return true;
            }

            // Admin with chatbot permission can read client/staff for review.
            if ($allowAdminRead && ! $write && $user->isAdmin() === false
                && method_exists($user, 'hasPermission')
                && $user->hasPermission('chatbot', 'view')
                && in_array($conversation->role, ['guest', 'tourist', 'staff'], true)) {
                // Staff should not open another user's conversations per plan.
                return false;
            }

            if ($allowAdminRead && ! $write && $user->isAdmin()
                && ($user->hasPermission('chatbot', 'view') || $user->isAdmin())) {
                return in_array($conversation->role, ['guest', 'tourist', 'staff'], true);
            }

            return false;
        }

        // Guests: must match session_key and have null user_id.
        return $conversation->user_id === null
            && $sessionKey
            && $conversation->session_key === $sessionKey;
    }

    public function toListItem(ChatbotConversation $conversation): array
    {
        $last = $conversation->relationLoaded('messages')
            ? $conversation->messages->last()
            : $conversation->messages()->latest('id')->first();

        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'role' => $conversation->role,
            'status' => $conversation->status,
            'title_locked' => (bool) $conversation->title_locked,
            'last_message_at' => optional($conversation->last_message_at)?->toIso8601String(),
            'updated_at' => optional($conversation->updated_at)?->toIso8601String(),
            'message_count' => $conversation->messages_count
                ?? $conversation->messages()->count(),
            'preview' => $last ? Str::limit($last->content, 80) : '',
            'user' => $conversation->user ? [
                'id' => $conversation->user->id,
                'name' => $conversation->user->name,
                'role' => $conversation->user->role,
            ] : null,
        ];
    }

    public function toDetail(ChatbotConversation $conversation): array
    {
        return array_merge($this->toListItem($conversation), [
            'session_key' => $conversation->session_key,
            'messages' => $conversation->messages->map(fn (ChatbotMessage $m) => [
                'id' => $m->id,
                'sender' => $m->sender,
                'content' => $m->content,
                'intent' => $m->intent,
                'created_at' => optional($m->created_at)?->toIso8601String(),
            ])->values()->all(),
        ]);
    }
}
