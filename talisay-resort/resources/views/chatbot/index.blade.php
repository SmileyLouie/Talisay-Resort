@extends('layouts.app')

@section('title', 'Bobords - Talisay Smart Tourism')

@section('content')

@php
    $initials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'G';
    $isAdmin = auth()->user()?->isAdmin();
    $leads = [
        'chats' => __('Try answers before guests see them.'),
        'history' => __('Review client and staff chatbot conversations.'),
        'replies' => __('Saved answers the chatbot gives when a guest message matches a keyword.'),
        'assistant' => __('Provider settings plus knowledge under Extra instructions.'),
    ];
    $botTabs = [
        'chats' => [__('Chats & testing'), 'bi-chat-dots', null],
        'replies' => [__('Chat replies'), 'bi-chat-left-text', $replyCount],
    ];
    if ($canManageBot && ! $isAdmin) {
        $botTabs['assistant'] = [__('AI assistant'), 'bi-robot', null];
    }
    if ($isAdmin) {
        $botTabs = [
            'chats' => [__('Chats & testing'), 'bi-chat-dots', null],
            'history' => [__('Chat history'), 'bi-clock-history', $historyTotal ?? 0],
            'replies' => [__('Chat replies'), 'bi-chat-left-text', $replyCount],
            'assistant' => [__('AI assistant'), 'bi-robot', null],
        ];
    }
    $historyGroup = $historyGroup ?? 'clients';
    $clientCount = $clientCount ?? 0;
    $staffCount = $staffCount ?? 0;
    $topics = ['rates' => 'Rates', 'hours' => 'Hours', 'policies' => 'Policies', 'directions' => 'Directions', 'facilities' => 'Facilities', 'booking_help' => 'Booking help', 'general' => 'General'];
@endphp

<div class="res-head bot-page-head">
    <div>
        <h1>{{ __('Bobords') }}</h1>
        <p>
            {{ $leads[$tab] }}
            @if($geminiConfigured)
                <span class="bot-status is-ready">{{ __('AI ready') }} · {{ $geminiModel }}</span>
            @else
                <span class="bot-status is-off">{{ __('AI not set up') }}</span>
            @endif
        </p>
    </div>
    @if($tab === 'history' && $totalInteractions > 0 && $canManageBot)
    <div class="res-head-actions">
        <form method="POST" action="{{ route('chatbot.logs.clear', ['tab' => 'history']) }}" onsubmit="return confirm({{ Js::from(__('Clear all chatbot conversation logs?')) }})">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-secondary-clean bot-clear-btn">
                <i class="bi bi-trash"></i>
                <span>{{ __('Clear logs') }}</span>
            </button>
        </form>
    </div>
    @endif
</div>

<nav class="staff-tabs bot-tabs" aria-label="{{ __('Bobords') }}">
    @foreach($botTabs as $key => [$label, $icon, $count])
        <a href="{{ route('chatbot.index', $key === 'chats' ? [] : ['tab' => $key]) }}" class="staff-tab {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif>
            <i class="bi {{ $icon }}"></i>
            <span>{{ $label }}</span>
            @if($count !== null)<span class="unit-filter-count">{{ $count }}</span>@endif
        </a>
    @endforeach
</nav>

@if($tab === 'replies')
@php
    $openReply = (string) old('_reply', '');
    $replyRows = $replies->map(fn ($r) => ['t' => $r->category, 's' => mb_strtolower($r->keyword.' '.$r->response)])->values();
    $topicCounts = $replies->countBy('category');
@endphp
<div class="bot-replies" x-data="{
        topic: 'all',
        q: '',
        adding: {{ $openReply === 'new' ? 'true' : 'false' }},
        editing: {{ ctype_digit($openReply) ? (int) $openReply : 'null' }},
        rows: {{ Js::from($replyRows) }},
        shows(r) { return (this.topic === 'all' || this.topic === r.t) && (this.q.trim() === '' || r.s.includes(this.q.trim().toLowerCase())); }
    }">
    <div class="bot-replies-bar">
        <label class="bot-replies-search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" x-model="q" class="form-control-clean" placeholder="{{ __('Search keywords or replies') }}" aria-label="{{ __('Search chat replies') }}">
        </label>
        @if($canManageBot)
        <button type="button" class="btn-ocean bot-replies-add" @click="adding = !adding; editing = null" :aria-expanded="adding ? 'true' : 'false'">
            <i class="bi bi-plus-lg"></i>
            <span>{{ __('Add reply') }}</span>
        </button>
        @endif
    </div>

    @if($replies->isNotEmpty())
    <div class="bot-topic-chips" role="group" aria-label="{{ __('Filter by topic') }}">
        <button type="button" :class="{ 'is-active': topic === 'all' }" @click="topic = 'all'">{{ __('All') }} <em>{{ $replies->count() }}</em></button>
        @foreach($topics as $key => $label)
            @if($topicCounts->get($key))
            <button type="button" :class="{ 'is-active': topic === '{{ $key }}' }" @click="topic = '{{ $key }}'">{{ __($label) }} <em>{{ $topicCounts->get($key) }}</em></button>
            @endif
        @endforeach
    </div>
    @endif

    @if($canManageBot)
    <form method="POST" action="{{ route('chatbot.intents.store') }}" class="bot-reply-card bot-reply-new" x-show="adding" x-cloak>
        @csrf
        <input type="hidden" name="_reply" value="new">
        <div class="bot-reply-card-head">
            <strong>{{ __('New chat reply') }}</strong>
            <span>{{ __('It is used by the chatbot as soon as you save it.') }}</span>
        </div>
        @include('chatbot.reply-fields', ['row' => null, 'useOld' => $openReply === 'new'])
        <div class="bot-reply-card-foot">
            <button type="button" class="btn-secondary-clean" @click="adding = false">{{ __('Cancel') }}</button>
            <button type="submit" class="btn-ocean"><i class="bi bi-check2-circle"></i><span>{{ __('Save reply') }}</span></button>
        </div>
    </form>
    @endif

    <div class="bot-reply-list">
        @forelse($replies as $reply)
        <article class="bot-reply {{ $reply->is_active ? '' : 'is-hidden' }}" x-show="shows(rows[{{ $loop->index }}])">
            <div class="bot-reply-row">
                <div class="bot-reply-main">
                    <div class="bot-reply-keys">
                        @foreach($reply->keywordList() as $keyword)
                            <span class="bot-key">{{ $keyword }}</span>
                        @endforeach
                    </div>
                    <p class="bot-reply-text">{{ \Illuminate\Support\Str::limit($reply->response, 240) }}</p>
                    <div class="bot-reply-meta">
                        <span class="bot-topic">{{ __($topics[$reply->category] ?? \Illuminate\Support\Str::headline($reply->category)) }}</span>
                        <span class="bot-reply-state {{ $reply->is_active ? 'is-on' : 'is-off' }}">{{ $reply->is_active ? __('In use') : __('Turned off') }}</span>
                    </div>
                </div>
                @if($canManageBot)
                <div class="bot-reply-actions">
                    <button type="button" class="res-icon-btn" title="{{ __('Edit') }}" aria-label="{{ __('Edit reply') }}"
                            @click="editing = editing === {{ $reply->id }} ? null : {{ $reply->id }}; adding = false"
                            :class="{ 'is-active': editing === {{ $reply->id }} }">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <form method="POST" action="{{ route('chatbot.intents.destroy', $reply) }}" onsubmit="return confirm({{ Js::from(__('Remove this chat reply?')) }})">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="res-icon-btn is-danger" title="{{ __('Remove') }}" aria-label="{{ __('Remove reply') }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </div>
                @endif
            </div>
            @if($canManageBot)
            <form method="POST" action="{{ route('chatbot.intents.update', $reply) }}" class="bot-reply-edit" x-show="editing === {{ $reply->id }}" x-cloak>
                @csrf
                @method('PUT')
                <input type="hidden" name="_reply" value="{{ $reply->id }}">
                @include('chatbot.reply-fields', ['row' => $reply, 'useOld' => $openReply === (string) $reply->id])
                <div class="bot-reply-card-foot">
                    <button type="button" class="btn-secondary-clean" @click="editing = null">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean"><i class="bi bi-check2-circle"></i><span>{{ __('Save changes') }}</span></button>
                </div>
            </form>
            @endif
        </article>
        @empty
        <div class="bot-reply-empty">
            <i class="bi bi-chat-left-text"></i>
            <p>{{ __('No chat replies yet.') }}</p>
            <span>{{ __('Add one so the chatbot can answer common questions the same way every time.') }}</span>
        </div>
        @endforelse
        @if($replies->isNotEmpty())
        <div class="bot-reply-empty" x-show="!rows.some(r => shows(r))" x-cloak>
            <i class="bi bi-search"></i>
            <p>{{ __('No replies match.') }}</p>
            <span>{{ __('Try another word or topic.') }}</span>
        </div>
        @endif
    </div>
</div>
@elseif($tab === 'assistant')
<div class="bot-assistant">
    @include('maintenance.ai-assistant')
</div>
@elseif($tab === 'history')
<div class="bot-workspace">
    <aside class="bot-rail">
        <a href="{{ route('chatbot.index') }}" class="btn-secondary-clean bot-new-chat">
            <i class="bi bi-chat-dots"></i>
            <span>{{ __('Back to testing') }}</span>
        </a>

        <div class="bot-rail-switch" role="tablist" aria-label="{{ __('Chat history groups') }}">
            <a href="{{ route('chatbot.index', ['tab' => 'history', 'group' => 'clients']) }}"
               class="bot-rail-switch-btn {{ $historyGroup === 'clients' ? 'is-active' : '' }}"
               @if($historyGroup === 'clients') aria-current="page" @endif>
                <span>{{ __('Clients') }}</span>
                <em>{{ $clientCount }}</em>
            </a>
            <a href="{{ route('chatbot.index', ['tab' => 'history', 'group' => 'staff']) }}"
               class="bot-rail-switch-btn {{ $historyGroup === 'staff' ? 'is-active' : '' }}"
               @if($historyGroup === 'staff') aria-current="page" @endif>
                <span>{{ __('Staff') }}</span>
                <em>{{ $staffCount }}</em>
            </a>
        </div>

        <label class="bot-rail-search" style="margin: 0 14px 8px;">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="botHistorySearch" class="form-control-clean" placeholder="{{ __('Search conversations') }}" aria-label="{{ __('Search conversations') }}">
        </label>

        <div class="bot-rail-label">
            {{ $historyGroup === 'staff' ? __('Staff chats') : __('Client chats') }}
            <em>{{ $conversations->total() }}</em>
        </div>

        <div class="bot-rail-list" id="botChatList">
            @forelse($conversations as $conversation)
                @php
                    $visitor = $conversation->user?->name ?? ($conversation->role === 'guest' ? 'Guest' : 'Client');
                    $roleLabel = match ($conversation->role) {
                        'admin' => __('Admin'),
                        'staff' => __('Staff'),
                        'tourist' => __('Tourist'),
                        default => __('Guest'),
                    };
                    $preview = Str::limit($conversation->preview(), 64);
                    $when = $conversation->last_message_at ?? $conversation->created_at;
                @endphp
                <button type="button"
                        class="bot-rail-item"
                        data-conversation-id="{{ $conversation->id }}"
                        data-title="{{ $conversation->title }}"
                        data-visitor="{{ $visitor }}"
                        data-meta="{{ $roleLabel }} · {{ $when?->diffForHumans() }} · {{ $conversation->messages_count }} msgs"
                        data-readonly="1">
                    <span class="pay-avatar staff-avatar">{{ $initials($visitor) }}</span>
                    <span class="bot-rail-copy">
                        <strong>{{ $conversation->title }}</strong>
                        <em>{{ $preview }}</em>
                        <small>{{ $visitor }} · {{ $when?->diffForHumans() }}</small>
                    </span>
                </button>
            @empty
                <div class="bot-rail-empty">
                    <i class="bi bi-clock-history"></i>
                    <p>{{ $historyGroup === 'staff' ? __('No staff chats yet.') : __('No client chats yet.') }}</p>
                </div>
            @endforelse
        </div>

        @if($conversations->hasPages())
        <div class="bot-rail-pages">
            {{ $conversations->links() }}
        </div>
        @endif
    </aside>

    <section class="bot-stage" id="botStage">
        <div class="bot-stage-view is-active" id="botHistoryEmpty">
            <div class="bot-stage-head">
                <div>
                    <h2>{{ $historyGroup === 'staff' ? __('Staff chat history') : __('Client chat history') }}</h2>
                    <p>{{ __('Pick a conversation on the left to read it.') }}</p>
                </div>
            </div>
            <div class="bot-rail-empty" style="margin: 48px auto; max-width: 360px;">
                <i class="bi bi-chat-left-text"></i>
                <p>{{ __('Select a chat to open it here.') }}</p>
            </div>
        </div>

        <div class="bot-stage-view" id="botLogView" hidden>
            <div class="bot-stage-head">
                <div>
                    <h2 id="botLogTitle">{{ __('Conversation') }}</h2>
                    <p id="botLogMeta">—</p>
                </div>
                <div class="res-head-actions">
                    @if($canManageBot)
                    <form method="POST" action="#" id="botLogDeleteForm" class="m-0" onsubmit="return confirm('Delete this conversation?')">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="tab" value="history">
                        <input type="hidden" name="group" value="{{ $historyGroup }}">
                        <button type="submit" class="btn-secondary-clean bot-clear-btn">
                            <i class="bi bi-trash"></i>
                            <span>Delete chat</span>
                        </button>
                    </form>
                    @endif
                </div>
            </div>
            <div class="bot-sim-stream bot-log-stream" id="botLogStream"></div>
        </div>
    </section>
</div>
@else
<div class="bot-workspace">
    <aside class="bot-rail">
        <div class="bot-rail-toolbar">
            <button type="button" class="btn-secondary-clean bot-new-chat" id="botNewChat">
                <i class="bi bi-plus-lg"></i>
                <span>{{ __('New chat') }}</span>
            </button>

            <label class="bot-rail-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="botOwnSearch" class="form-control-clean" placeholder="{{ __('Search my chats') }}" aria-label="{{ __('Search my chats') }}">
            </label>
        </div>

        <div class="bot-rail-label">{{ __('My test chats') }} <em id="botOwnCount">{{ $conversations->total() }}</em></div>
        <div class="bot-rail-list" id="botChatList">
            @forelse($conversations as $conversation)
                @php
                    $preview = Str::limit($conversation->preview(), 64);
                    $when = $conversation->last_message_at ?? $conversation->created_at;
                @endphp
                <button type="button"
                        class="bot-rail-item"
                        data-conversation-id="{{ $conversation->id }}"
                        data-title="{{ $conversation->title }}"
                        data-visitor="{{ $conversation->title }}"
                        data-meta="{{ $when?->diffForHumans() }} · {{ $conversation->messages_count }} msgs"
                        data-readonly="0">
                    <span class="pay-avatar staff-avatar">{{ $initials($conversation->title) }}</span>
                    <span class="bot-rail-copy">
                        <strong>{{ $conversation->title }}</strong>
                        <em>{{ $preview }}</em>
                        <small>{{ $when?->diffForHumans() }} · {{ $conversation->messages_count }} msgs</small>
                    </span>
                </button>
            @empty
                <div class="bot-rail-empty">
                    <i class="bi bi-chat-dots"></i>
                    <p>{{ __('Your test chats will show up here.') }}</p>
                </div>
            @endforelse
        </div>
        @if($conversations->hasPages())
        <div class="bot-rail-pages">
            {{ $conversations->links() }}
        </div>
        @endif
    </aside>

    <section class="bot-stage" id="botStage">
        {{-- Simulator (default / New chat) --}}
        <div class="bot-stage-view is-active" id="botSimView">
            <div class="bot-stage-head">
                <div>
                    <h2 id="botSimTitle">{{ __('Test chat') }}</h2>
                    <p id="botSimMeta">{{ __('Try answers before guests see them.') }}</p>
                </div>
                <div class="bot-sim-tools">
                    <select id="simRoleSelect" class="form-select-clean bot-role" onchange="resetSimulatorChat(true)" aria-label="{{ __('Guest (public)') }}">
                        <option value="guest" selected>{{ __('Guest (public)') }}</option>
                        <option value="tourist">{{ __('Tourist (logged in)') }}</option>
                        <option value="staff">{{ __('Staff') }}</option>
                        <option value="admin">{{ __('Admin') }}</option>
                    </select>
                    <button type="button" id="botRenameChat" class="res-icon-btn" title="{{ __('Rename') }}" hidden>
                        <i class="bi bi-pencil"></i>
                    </button>
                    <button type="button" onclick="resetSimulatorChat(true)" class="res-icon-btn" title="{{ __('Reset chat') }}">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>
            </div>

            <div id="testChatBox" class="bot-sim-stream" aria-live="polite"></div>

            <div class="bot-sim-chips">
                <div id="quickTestPrompts">
                    <button type="button" data-chip="What are your room rates?">{{ __('Room rates') }}</button>
                    <button type="button" data-chip="Tell me about your cottages and amenities">{{ __('Cottages & amenities') }}</button>
                    <button type="button" data-chip="What time is check in and check out?">{{ __('Check-in / check-out') }}</button>
                    <button type="button" data-chip="Can we hold an event or full-resort booking?">{{ __('Full resort booking') }}</button>
                </div>
            </div>

            <div class="bot-sim-compose">
                <input type="text"
                       id="testChatInput"
                       placeholder="{{ $geminiConfigured ? __('Type your message...') : __('Set up an AI key in Settings to chat.') }}"
                       class="form-control-clean"
                       @disabled(! $geminiConfigured)
                       onkeydown="if(event.key==='Enter') testChat()">
                <button type="button" id="testChatSendBtn" onclick="testChat()" class="btn-ocean bot-send" aria-label="{{ __('Send message') }}" @disabled(! $geminiConfigured)>
                    <i class="bi bi-send-fill"></i>
                </button>
            </div>
        </div>

        {{-- Read-only history conversation --}}
        <div class="bot-stage-view" id="botLogView" hidden>
            <div class="bot-stage-head">
                <div>
                    <h2 id="botLogTitle">{{ __('Conversation') }}</h2>
                    <p id="botLogMeta">—</p>
                </div>
                <div class="res-head-actions">
                    @if(auth()->user()->isAdmin() || auth()->user()->hasPermission('chatbot', 'manage'))
                    <form method="POST" action="#" id="botLogDeleteForm" class="m-0" onsubmit="return confirm('Delete this conversation?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-secondary-clean bot-clear-btn">
                            <i class="bi bi-trash"></i>
                            <span>Delete chat</span>
                        </button>
                    </form>
                    @endif
                    <button type="button" class="btn-secondary-clean" id="botBackToSim">
                        <i class="bi bi-plus-lg"></i>
                        <span>{{ __('New chat') }}</span>
                    </button>
                </div>
            </div>
            <div class="bot-sim-stream bot-log-stream" id="botLogStream"></div>
        </div>

    </section>
</div>
@endif

@endsection

@push('scripts')
<script>
let conversationHistory = [];
let activeConversationId = null;
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

function escapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatSimulatorMessage(text) {
    if (!text) return '';
    let escaped = String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');

    escaped = escaped.replace(/^[•\-\*]\s+(.*)$/gm, '<div class="bot-bullet"><span>•</span><span>$1</span></div>');

    return escaped
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/\n/g, '<br>');
}

function showBotView(viewId) {
    document.querySelectorAll('.bot-stage-view').forEach(view => {
        const on = view.id === viewId;
        view.classList.toggle('is-active', on);
        view.hidden = !on;
    });
    if (viewId !== 'botLogView' && viewId !== 'botSimView') {
        document.querySelectorAll('.bot-rail-item').forEach(item => item.classList.remove('is-active'));
    }
}

function testChipClick(chipText) {
    const input = document.getElementById('testChatInput');
    if (input) input.value = chipText;
    testChat();
}

function resetSimulatorChat(forceNew = false) {
    conversationHistory = [];
    if (forceNew) activeConversationId = null;
    const box = document.getElementById('testChatBox');
    const roleSelect = document.getElementById('simRoleSelect');
    const role = roleSelect ? roleSelect.value : 'guest';
    const renameBtn = document.getElementById('botRenameChat');
    if (renameBtn) renameBtn.hidden = !activeConversationId;

    const titleEl = document.getElementById('botSimTitle');
    const metaEl = document.getElementById('botSimMeta');
    if (titleEl && !activeConversationId) titleEl.textContent = 'Test chat';
    if (metaEl && !activeConversationId) metaEl.textContent = 'Try answers before guests see them.';

    let greeting = '';
    if (role === 'guest') {
        greeting = '<strong>Hello!</strong> I am <strong>Bobords</strong>, the AI assistant for Talisay Beach Resort. Ask me about room rates, cottages, check-in rules, or amenities.';
    } else if (role === 'tourist') {
        greeting = '<strong>Hello!</strong> I can help with your bookings, payments, or activities at the resort.';
    } else {
        greeting = '<strong>Hello!</strong> Ask me about today’s capacity, schedules, or facility status.';
    }

    if (!box) return;
    box.innerHTML = `<div class="bot-bubble bot-bubble-bot">${greeting}</div>`;
}

function renderThreadMessages(box, messages) {
    if (!box) return;
    box.innerHTML = '';
    (messages || []).forEach(m => {
        const sender = m.sender === 'user' ? 'user' : 'bot';
        const html = sender === 'user' ? escapeHtml(m.content) : formatSimulatorMessage(m.content);
        box.innerHTML += `<div class="bot-bubble bot-bubble-${sender}">${html}</div>`;
    });
    box.scrollTop = box.scrollHeight;
}

async function testChat() {
    const input = document.getElementById('testChatInput');
    const sendBtn = document.getElementById('testChatSendBtn');
    if (!input || input.disabled) return;
    const msg = input.value.trim();
    if (!msg) return;

    const roleSelect = document.getElementById('simRoleSelect');
    const simulatedRole = roleSelect ? roleSelect.value : 'guest';
    const box = document.getElementById('testChatBox');

    box.innerHTML += `<div class="bot-bubble bot-bubble-user">${escapeHtml(msg)}</div>`;
    input.value = '';
    input.disabled = true;
    if (sendBtn) sendBtn.disabled = true;

    const typingId = 'simTyping_' + Date.now();
    box.innerHTML += `
        <div id="${typingId}" class="bot-bubble bot-bubble-bot bot-typing">
            <span></span><span></span><span></span>
            <em>Typing…</em>
        </div>
    `;
    box.scrollTop = box.scrollHeight;

    try {
        const payload = {
            message: msg,
            session_id: 'playground_admin',
            simulated_role: simulatedRole,
            history: conversationHistory
        };
        if (activeConversationId) payload.conversation_id = activeConversationId;

        const res = await fetch('/api/chatbot/message', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        document.getElementById(typingId)?.remove();

        const reply = data.response || data.reply || 'I am sorry, I could not process your inquiry right now.';
        box.innerHTML += `<div class="bot-bubble bot-bubble-bot">${formatSimulatorMessage(reply)}</div>`;

        if (data.conversation_id) {
            activeConversationId = data.conversation_id;
            const renameBtn = document.getElementById('botRenameChat');
            if (renameBtn) renameBtn.hidden = false;
            if (data.title) {
                const titleEl = document.getElementById('botSimTitle');
                if (titleEl) titleEl.textContent = data.title;
            }
            upsertRailItem(data.conversation_id, data.title || msg, reply);
        }

        conversationHistory.push({ role: 'user', text: msg });
        conversationHistory.push({ role: 'bot', text: reply });
        if (conversationHistory.length > 8) conversationHistory = conversationHistory.slice(-8);

        if (data.chips && Array.isArray(data.chips) && data.chips.length > 0) {
            let chipsHtml = '<div class="bot-inline-chips">';
            data.chips.forEach(c => {
                const label = escapeHtml(c);
                chipsHtml += `<button type="button" data-chip="${label}">${label}</button>`;
            });
            chipsHtml += '</div>';
            box.innerHTML += chipsHtml;
        }
    } catch (e) {
        document.getElementById(typingId)?.remove();
        box.innerHTML += '<div class="bot-bubble bot-bubble-error">Could not reach the AI service. Check the logs and try again.</div>';
    } finally {
        input.disabled = false;
        if (sendBtn) sendBtn.disabled = false;
        input.focus();
        box.scrollTop = box.scrollHeight;
    }
}

function upsertRailItem(id, title, preview) {
    const list = document.getElementById('botChatList');
    if (!list) return;
    list.querySelector('.bot-rail-empty')?.remove();
    let btn = list.querySelector(`[data-conversation-id="${id}"]`);
    if (!btn) {
        btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'bot-rail-item is-active';
        btn.setAttribute('data-conversation-id', id);
        btn.setAttribute('data-readonly', '0');
        btn.innerHTML = `<span class="pay-avatar staff-avatar">${escapeHtml((title || 'C').charAt(0).toUpperCase())}</span>
            <span class="bot-rail-copy"><strong></strong><em></em><small>Just now</small></span>`;
        btn.addEventListener('click', () => openConversation(btn));
        list.prepend(btn);
        const countEl = document.getElementById('botOwnCount');
        if (countEl) countEl.textContent = String((parseInt(countEl.textContent, 10) || 0) + 1);
    }
    btn.setAttribute('data-title', title || 'Conversation');
    btn.setAttribute('data-visitor', title || 'Conversation');
    btn.setAttribute('data-meta', 'Just now');
    const strong = btn.querySelector('strong');
    const em = btn.querySelector('em');
    if (strong) strong.textContent = title || 'Conversation';
    if (em) em.textContent = (preview || '').slice(0, 64);
    document.querySelectorAll('.bot-rail-item').forEach(item => item.classList.toggle('is-active', item === btn));
}

async function openConversation(btn) {
    const id = btn.getAttribute('data-conversation-id');
    if (!id) return;
    const readonly = btn.getAttribute('data-readonly') === '1';
    document.querySelectorAll('.bot-rail-item').forEach(item => item.classList.toggle('is-active', item === btn));

    const deleteForm = document.getElementById('botLogDeleteForm');
    if (deleteForm) {
        const params = new URLSearchParams();
        const tabInput = deleteForm.querySelector('input[name="tab"]');
        const groupInput = deleteForm.querySelector('input[name="group"]');
        if (tabInput?.value) params.set('tab', tabInput.value);
        if (groupInput?.value) params.set('group', groupInput.value);
        deleteForm.action = '/chatbot/conversations/' + encodeURIComponent(id) + (params.toString() ? ('?' + params.toString()) : '');
    }

    try {
        const res = await fetch('/api/chatbot/conversations/' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
        });
        if (!res.ok) throw new Error('load failed');
        const json = await res.json();
        const data = json.data || {};
        const messages = data.messages || [];

        if (readonly) {
            const empty = document.getElementById('botHistoryEmpty');
            if (empty) empty.hidden = true;
            document.getElementById('botLogTitle').textContent = data.title || btn.getAttribute('data-title') || 'Conversation';
            document.getElementById('botLogMeta').textContent = btn.getAttribute('data-meta') || '';
            renderThreadMessages(document.getElementById('botLogStream'), messages);
            showBotView('botLogView');
            return;
        }

        activeConversationId = Number(data.id) || Number(id);
        conversationHistory = messages.slice(-8).map(m => ({
            role: m.sender === 'user' ? 'user' : 'bot',
            text: m.content
        }));
        const titleEl = document.getElementById('botSimTitle');
        const metaEl = document.getElementById('botSimMeta');
        if (titleEl) titleEl.textContent = data.title || 'Conversation';
        if (metaEl) metaEl.textContent = btn.getAttribute('data-meta') || 'Continue this chat';
        const renameBtn = document.getElementById('botRenameChat');
        if (renameBtn) renameBtn.hidden = false;
        renderThreadMessages(document.getElementById('testChatBox'), messages);
        showBotView('botSimView');
        document.getElementById('testChatInput')?.focus();
    } catch (e) {
        alert('Could not load that conversation.');
    }
}

document.getElementById('botNewChat')?.addEventListener('click', () => {
    showBotView('botSimView');
    resetSimulatorChat(true);
    document.querySelectorAll('.bot-rail-item').forEach(item => item.classList.remove('is-active'));
    document.getElementById('testChatInput')?.focus();
});

document.getElementById('botBackToSim')?.addEventListener('click', () => {
    showBotView('botSimView');
    resetSimulatorChat(true);
});

document.getElementById('botRenameChat')?.addEventListener('click', async () => {
    if (!activeConversationId) return;
    const current = document.getElementById('botSimTitle')?.textContent || '';
    const title = prompt('Rename conversation', current);
    if (!title || !title.trim()) return;
    try {
        const res = await fetch('/api/chatbot/conversations/' + activeConversationId, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ title: title.trim() })
        });
        const json = await res.json();
        if (!res.ok) throw new Error('rename failed');
        const newTitle = json.data?.title || title.trim();
        const titleEl = document.getElementById('botSimTitle');
        if (titleEl) titleEl.textContent = newTitle;
        const btn = document.querySelector(`.bot-rail-item[data-conversation-id="${activeConversationId}"]`);
        if (btn) {
            btn.setAttribute('data-title', newTitle);
            const strong = btn.querySelector('strong');
            if (strong) strong.textContent = newTitle;
        }
    } catch (e) {
        alert('Could not rename conversation.');
    }
});

document.querySelectorAll('.bot-rail-item').forEach(btn => {
    btn.addEventListener('click', () => openConversation(btn));
});

function wireSearch(inputId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        document.querySelectorAll('#botChatList .bot-rail-item').forEach(item => {
            const hay = ((item.getAttribute('data-title') || '') + ' ' + (item.querySelector('em')?.textContent || '')).toLowerCase();
            item.hidden = q !== '' && !hay.includes(q);
        });
    });
}
wireSearch('botOwnSearch');
wireSearch('botHistorySearch');

document.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-chip]');
    if (!chip) return;
    const testBox = document.getElementById('testChatBox');
    const quickPrompts = document.getElementById('quickTestPrompts');
    if (!(testBox && testBox.contains(chip)) && !(quickPrompts && quickPrompts.contains(chip))) return;
    showBotView('botSimView');
    testChipClick(chip.getAttribute('data-chip') || chip.textContent.trim());
});

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('testChatBox')) resetSimulatorChat(true);
});
</script>
@endpush
