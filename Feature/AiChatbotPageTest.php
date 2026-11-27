<?php

namespace Tests\Feature;

use App\Models\ChatbotConversation;
use App\Models\ChatbotIntent;
use App\Models\StaffPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiChatbotPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User', 'is_active' => true]);
    }

    private function staffWithChatbot(array $actions): User
    {
        $staff = User::factory()->create([
            'role' => 'staff', 'is_active' => true, 'account_status' => 'active', 'staff_id' => 'TBR-STF-2'.count($actions).'1',
        ]);
        StaffPermission::create(['user_id' => $staff->id, 'module' => 'chatbot', 'actions' => $actions]);

        return $staff->fresh();
    }

    public function test_admin_finds_the_chatbot_inside_file_maintenance_with_four_tabs(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('chatbot.index'))
            ->assertOk()
            ->assertSee('Chats &amp; testing', false)
            ->assertSee('Chat history')
            ->assertSee('Chat replies')
            ->assertSee('AI assistant')
            ->assertSee('Knowledge')
            ->assertSee('id="testChatBox"', false)
            ->assertSee('staff-tab', false)
            ->assertDontSee('id="botOpenKnowledge"', false)
            ->getContent();
        $this->assertStringContainsString('tab=history', $html);
        $this->assertStringContainsString('tab=knowledge', $html);

        $this->actingAs($this->admin)
            ->get(route('chatbot.index', ['tab' => 'knowledge']))
            ->assertOk()
            ->assertSee('Knowledge &amp; instructions', false)
            ->assertSee('Save knowledge');

        $menu = strpos($html, 'id="fmSidebarMenu"');
        $chatbotLink = strpos($html, 'href="'.route('chatbot.index').'" class="sidebar-sublink active"');
        $this->assertNotFalse($menu);
        $this->assertNotFalse($chatbotLink, 'AI Chatbot should be an active item in the File Maintenance dropdown.');
        $this->assertGreaterThan($menu, $chatbotLink);
        $this->assertStringNotContainsString('sidebar-text">AI Chatbot', $html);
        $this->assertStringNotContainsString('href="'.route('maintenance.section', 'replies').'"', $html);
        $this->assertStringNotContainsString('href="'.route('maintenance.section', 'assistant').'"', $html);
        foreach ([route('maintenance.section', 'resort'), route('maintenance.section', 'rules'), route('settings.index', ['tab' => 'hours']), route('settings.index', ['tab' => 'policies'])] as $moved) {
            $this->assertStringNotContainsString('href="'.$moved.'" class="sidebar-sublink', $html);
        }
    }

    public function test_old_file_maintenance_pages_open_the_matching_tab(): void
    {
        $this->actingAs($this->admin)->get(route('maintenance.section', 'replies'))
            ->assertRedirect(route('chatbot.index', ['tab' => 'replies']));
        $this->actingAs($this->admin)->get(route('maintenance.section', 'assistant'))
            ->assertRedirect(route('chatbot.index', ['tab' => 'assistant']));

        $this->actingAs($this->admin)->get(route('chatbot.index', ['tab' => 'assistant']))
            ->assertOk()
            ->assertSee('AI assistant (bring your own key)')
            ->assertSee(route('settings.chatbot.save'), false);
    }

    public function test_admin_adds_edits_and_removes_chat_replies_on_the_replies_tab(): void
    {
        $this->actingAs($this->admin)->post(route('chatbot.intents.store'), [
            '_reply' => 'new', 'keyword' => 'pool, swimming', 'category' => 'facilities',
            'response' => 'The pool is open from 7 AM to 9 PM.', 'is_active' => '0',
        ])->assertRedirect(route('chatbot.index', ['tab' => 'replies']))->assertSessionHas('success', 'Chat reply added.');

        $reply = ChatbotIntent::where('keyword', 'pool, swimming')->firstOrFail();
        $this->assertFalse((bool) $reply->is_active);

        $this->actingAs($this->admin)->get(route('chatbot.index', ['tab' => 'replies']))
            ->assertOk()
            ->assertSee('class="bot-key">pool</span>', false)
            ->assertSee('class="bot-key">swimming</span>', false)
            ->assertSee('Turned off')
            ->assertSee(route('chatbot.intents.update', $reply), false);

        $this->actingAs($this->admin)->put(route('chatbot.intents.update', $reply), [
            '_reply' => (string) $reply->id, 'keyword' => 'pool', 'category' => 'hours',
            'response' => 'Pool hours are 7 AM to 9 PM.', 'is_active' => '1',
        ])->assertRedirect(route('chatbot.index', ['tab' => 'replies']));
        $this->assertTrue((bool) $reply->fresh()->is_active);
        $this->assertSame('hours', $reply->fresh()->category);

        $this->actingAs($this->admin)->put(route('chatbot.intents.update', $reply), [
            '_reply' => (string) $reply->id, 'keyword' => '', 'category' => 'hours', 'response' => 'x',
        ])->assertSessionHasErrors('keyword');

        $this->actingAs($this->admin)->delete(route('chatbot.intents.destroy', $reply))
            ->assertRedirect(route('chatbot.index', ['tab' => 'replies']));
        $this->assertNull($reply->fresh());
    }

    public function test_file_maintenance_reply_forms_return_to_the_chatbot_tab(): void
    {
        $this->actingAs($this->admin)->post(route('maintenance.store', 'replies'), [
            'keyword' => 'parking', 'category' => 'facilities', 'response' => 'Free parking.', 'is_active' => '1',
        ])->assertRedirect(route('chatbot.index', ['tab' => 'replies']));
    }

    public function test_staff_with_chatbot_access_keep_it_in_management_without_the_ai_key_tab(): void
    {
        $viewer = $this->staffWithChatbot(['view']);

        $html = $this->actingAs($viewer)
            ->get(route('chatbot.index', ['tab' => 'assistant']))
            ->assertOk()
            ->assertSee('id="testChatBox"', false)
            ->assertDontSee('AI assistant (bring your own key)')
            ->assertDontSee('id="fmSidebarMenu"', false)
            ->getContent();
        $this->assertStringContainsString('sidebar-text">AI Chatbot', $html);

        $this->actingAs($viewer)->get(route('chatbot.index', ['tab' => 'replies']))
            ->assertOk()
            ->assertDontSee('Add reply');

        $manager = $this->staffWithChatbot(['view', 'manage']);
        $this->actingAs($manager)->get(route('chatbot.index', ['tab' => 'replies']))
            ->assertOk()
            ->assertSee('Add reply');

        $this->actingAs($viewer)->get(route('chatbot.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('id="testChatBox"', false)
            ->assertDontSee('Client chats')
            ->assertDontSee('Staff chats');
    }

    public function test_admin_chat_history_separates_client_and_staff_conversations(): void
    {
        $tourist = User::factory()->create(['role' => 'tourist', 'name' => 'Ana Guest', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Rico Staff', 'is_active' => true]);

        ChatbotConversation::create([
            'user_id' => null, 'role' => 'guest', 'session_key' => 'public-1', 'title' => 'Room Rates',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $tourist->id, 'role' => 'tourist', 'session_key' => 'tourist-1', 'title' => 'Check-in time?',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $staff->id, 'role' => 'staff', 'session_key' => 'staff-1', 'title' => 'Capacity today?',
            'last_message_at' => now(),
        ]);
        ChatbotConversation::create([
            'user_id' => $this->admin->id, 'role' => 'admin', 'session_key' => 'admin-1', 'title' => 'hi',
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
            ->assertDontSee('bot-history-link', false)
            ->assertDontSee('Rico Staff')
            ->assertDontSee('Ana Guest');
    }
}
