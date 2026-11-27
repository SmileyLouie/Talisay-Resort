<?php

namespace Tests\Feature;

use App\Models\ChatbotConversation;
use App\Models\ChatbotLog;
use App\Models\ChatbotMessage;
use App\Models\User;
use App\Services\ChatbotConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatbotConversationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tourist;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User', 'is_active' => true]);
        $this->tourist = User::factory()->create(['role' => 'tourist', 'name' => 'Ana Guest', 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => 'staff', 'name' => 'Rico Staff', 'is_active' => true, 'account_status' => 'active']);
    }

    public function test_multiple_messages_same_conversation_id_stay_one_conversation(): void
    {
        $first = $this->actingAs($this->tourist)
            ->postJson('/api/chatbot/message', ['message' => 'Hello there', 'session_id' => 't-1'])
            ->assertOk()
            ->json();

        $conversationId = $first['conversation_id'];
        $this->assertNotEmpty($conversationId);
        $this->assertNotEmpty($first['title']);

        $this->actingAs($this->tourist)
            ->postJson('/api/chatbot/message', [
                'message' => 'What are room rates?',
                'session_id' => 't-1',
                'conversation_id' => $conversationId,
            ])
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversationId);

        $this->assertSame(1, ChatbotConversation::where('user_id', $this->tourist->id)->count());
        $this->assertSame(4, ChatbotMessage::where('conversation_id', $conversationId)->count());
    }

    public function test_new_chat_without_id_creates_new_conversation(): void
    {
        $a = $this->actingAs($this->tourist)
            ->postJson('/api/chatbot/message', ['message' => 'First chat', 'session_id' => 't-2'])
            ->json('conversation_id');

        $b = $this->actingAs($this->tourist)
            ->postJson('/api/chatbot/message', ['message' => 'Second chat', 'session_id' => 't-2'])
            ->json('conversation_id');

        $this->assertNotSame($a, $b);
        $this->assertSame(2, ChatbotConversation::where('user_id', $this->tourist->id)->count());
    }

    public function test_admin_testing_list_shows_conversations_not_per_turn_logs(): void
    {
        $this->actingAs($this->admin)->postJson('/api/chatbot/message', [
            'message' => 'hi',
            'session_id' => 'playground_admin',
            'simulated_role' => 'guest',
        ])->assertOk();

        $conversationId = ChatbotConversation::where('user_id', $this->admin->id)->value('id');
        $this->actingAs($this->admin)->postJson('/api/chatbot/message', [
            'message' => 'fdhgf',
            'session_id' => 'playground_admin',
            'conversation_id' => $conversationId,
            'simulated_role' => 'guest',
        ])->assertOk();

        $this->assertSame(1, ChatbotConversation::where('user_id', $this->admin->id)->count());
        $this->assertSame(4, ChatbotMessage::where('conversation_id', $conversationId)->count());

        $html = $this->actingAs($this->admin)->get(route('chatbot.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-conversation-id="'.$conversationId.'"'));
        $this->assertStringContainsString('My test chats', $html);
    }

    public function test_client_and_staff_history_separation_excludes_admin_chats(): void
    {
        ChatbotConversation::create([
            'user_id' => null, 'role' => 'guest', 'session_key' => 'g1', 'title' => 'Room Rates',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $this->tourist->id, 'role' => 'tourist', 'session_key' => 't1', 'title' => 'Check-in time?',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $this->staff->id, 'role' => 'staff', 'session_key' => 's1', 'title' => 'Capacity today?',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $this->admin->id, 'role' => 'admin', 'session_key' => 'a1', 'title' => 'hi',
            'last_message_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('chatbot.index', ['tab' => 'history', 'group' => 'clients']))
            ->assertOk()
            ->assertSee('Client chats')
            ->assertSee('Room Rates')
            ->assertSee('Ana Guest')
            ->assertDontSee('Rico Staff')
            ->assertDontSee('Capacity today?');

        $this->actingAs($this->admin)
            ->get(route('chatbot.index', ['tab' => 'history', 'group' => 'staff']))
            ->assertOk()
            ->assertSee('Staff chats')
            ->assertSee('Rico Staff')
            ->assertSee('Capacity today?')
            ->assertDontSee('Room Rates')
            ->assertDontSee('Ana Guest')
            ->assertDontSee('>hi</strong>', false);

        $this->actingAs($this->admin)
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('My test chats')
            ->assertSee('>hi</strong>', false)
            ->assertDontSee('Rico Staff')
            ->assertDontSee('Ana Guest');
    }

    public function test_tourist_cannot_fetch_another_users_conversation(): void
    {
        $other = User::factory()->create(['role' => 'tourist', 'is_active' => true]);
        $conversation = ChatbotConversation::create([
            'user_id' => $other->id,
            'role' => 'tourist',
            'session_key' => 'other',
            'title' => 'Private',
            'last_message_at' => now(),
        ]);

        $this->actingAs($this->tourist)
            ->getJson('/api/chatbot/conversations/'.$conversation->id)
            ->assertNotFound();
    }

    public function test_title_set_on_first_message_and_rename_locks_title(): void
    {
        $response = $this->actingAs($this->tourist)
            ->postJson('/api/chatbot/message', ['message' => 'how much are cottages', 'session_id' => 't-title'])
            ->assertOk()
            ->json();

        $conversation = ChatbotConversation::findOrFail($response['conversation_id']);
        $this->assertNotSame('New chat', $conversation->title);
        $this->assertFalse($conversation->title_locked);

        $this->actingAs($this->tourist)
            ->patchJson('/api/chatbot/conversations/'.$conversation->id, ['title' => 'Cottage pricing'])
            ->assertOk();

        $conversation->refresh();
        $this->assertSame('Cottage pricing', $conversation->title);
        $this->assertTrue($conversation->title_locked);

        app(ChatbotConversationService::class)->generateTitle($conversation->fresh(['messages']));
        $this->assertSame('Cottage pricing', $conversation->fresh()->title);
    }

    public function test_guest_access_requires_matching_session_key(): void
    {
        $conversation = ChatbotConversation::create([
            'user_id' => null,
            'role' => 'guest',
            'session_key' => 'landing_abc',
            'title' => 'Guest chat',
            'last_message_at' => now(),
        ]);

        $this->getJson('/api/chatbot/conversations/'.$conversation->id.'?session_id=wrong')
            ->assertNotFound();

        $this->getJson('/api/chatbot/conversations/'.$conversation->id.'?session_id=landing_abc')
            ->assertOk()
            ->assertJsonPath('data.id', $conversation->id);
    }

    public function test_old_chatbot_logs_backfill_groups_by_session(): void
    {
        ChatbotLog::create([
            'user_id' => $this->tourist->id, 'session_id' => 'legacy-1',
            'message' => 'Hello', 'response' => 'Hi', 'intent' => 'general',
        ]);
        ChatbotLog::create([
            'user_id' => $this->tourist->id, 'session_id' => 'legacy-1',
            'message' => 'Rates?', 'response' => '1500', 'intent' => 'rates',
        ]);
        ChatbotLog::create([
            'user_id' => $this->tourist->id, 'session_id' => 'legacy-2',
            'message' => 'Hours?', 'response' => '2 PM', 'intent' => 'hours',
        ]);

        $groups = ChatbotLog::query()
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ChatbotLog $log) => ($log->user_id ?? 'guest').'|'.$log->session_id);

        $this->assertCount(2, $groups);

        foreach ($groups as $logs) {
            $first = $logs->first();
            $conversation = ChatbotConversation::create([
                'user_id' => $first->user_id,
                'role' => 'tourist',
                'session_key' => $first->session_id,
                'title' => \Illuminate\Support\Str::limit(trim((string) $first->message), 60, '') ?: 'Conversation',
                'last_message_at' => $logs->max('created_at'),
            ]);
            foreach ($logs as $log) {
                ChatbotMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender' => 'user',
                    'content' => (string) $log->message,
                ]);
                ChatbotMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender' => 'assistant',
                    'content' => (string) $log->response,
                    'intent' => $log->intent,
                ]);
            }
        }

        $this->assertSame(2, ChatbotConversation::where('user_id', $this->tourist->id)->whereIn('session_key', ['legacy-1', 'legacy-2'])->count());
        $legacyOne = ChatbotConversation::where('session_key', 'legacy-1')->firstOrFail();
        $this->assertSame(4, $legacyOne->messages()->count());
        $this->assertSame('Hello', $legacyOne->title);
    }
}
