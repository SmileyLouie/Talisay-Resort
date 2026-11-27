<?php

use App\Models\ChatbotLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20)->default('guest'); // guest|tourist|staff|admin
            $table->string('session_key')->nullable();
            $table->string('title')->default('New chat');
            $table->boolean('title_locked')->default(false);
            $table->string('status', 20)->default('active'); // active|archived
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
            $table->index(['role', 'last_message_at']);
            $table->index('session_key');
        });

        Schema::create('chatbot_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chatbot_conversations')->cascadeOnDelete();
            $table->string('sender', 20); // user|assistant
            $table->text('content');
            $table->string('intent')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        $this->backfillFromLogs();
    }

    private function backfillFromLogs(): void
    {
        if (! Schema::hasTable('chatbot_logs')) {
            return;
        }

        $groups = ChatbotLog::query()
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ChatbotLog $log) => ($log->user_id ?? 'guest').'|'.$log->session_id);

        foreach ($groups as $logs) {
            /** @var \Illuminate\Support\Collection<int, ChatbotLog> $logs */
            $first = $logs->first();
            $role = 'guest';
            if ($first->user_id) {
                $role = DB::table('users')->where('id', $first->user_id)->value('role') ?: 'tourist';
            }

            $title = Str::limit(trim((string) $first->message), 60, '') ?: 'Conversation';
            $title = trim($title) !== '' ? $title : 'Conversation';

            $conversationId = DB::table('chatbot_conversations')->insertGetId([
                'user_id' => $first->user_id,
                'role' => in_array($role, ['guest', 'tourist', 'staff', 'admin'], true) ? $role : 'guest',
                'session_key' => $first->session_id,
                'title' => $title,
                'title_locked' => false,
                'status' => 'active',
                'last_message_at' => $logs->max('created_at'),
                'created_at' => $first->created_at,
                'updated_at' => $logs->max('updated_at') ?? $logs->max('created_at'),
            ]);

            $rows = [];
            foreach ($logs as $log) {
                $created = $log->created_at ?? now();
                $rows[] = [
                    'conversation_id' => $conversationId,
                    'sender' => 'user',
                    'content' => (string) $log->message,
                    'intent' => null,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
                $rows[] = [
                    'conversation_id' => $conversationId,
                    'sender' => 'assistant',
                    'content' => (string) $log->response,
                    'intent' => $log->intent,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('chatbot_messages')->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_messages');
        Schema::dropIfExists('chatbot_conversations');
    }
};
