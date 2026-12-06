<?php

namespace Tests\Feature\Admin;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\SendOutboundMessage;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsConversations;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use BuildsConversations;
    use RefreshDatabase;

    public function test_requires_the_admin_token(): void
    {
        $this->getJson('/api/admin/conversations')->assertUnauthorized();
        $this->getJson('/api/admin/conversations', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_panel_api_is_closed_when_no_token_is_configured(): void
    {
        config(['admin.api_token' => null]);

        $this->getJson('/api/admin/conversations', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_lists_conversations_newest_first_with_last_message(): void
    {
        $old = $this->conversation('5511111111111');
        $this->inbound($old, 'mensagem antiga');
        $old->update(['last_message_at' => now()->subHour()]);

        $new = $this->conversation('5522222222222');
        $this->inbound($new, 'oi');
        $this->outbound($new, 'Olá!');
        $new->update(['last_message_at' => now()]);

        $this->admin()->getJson('/api/admin/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.0.last_message.body', 'Olá!')
            ->assertJsonPath('data.0.last_message.author', 'agent')
            ->assertJsonPath('data.0.awaiting_reply', false)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.1.awaiting_reply', true)
            ->assertJsonPath('data.1.within_service_window', true);
    }

    public function test_filters_by_status_and_searches_name_or_number(): void
    {
        $bot = $this->conversation('5511111111111');
        $human = $this->conversation('5522222222222');
        $human->update(['status' => ConversationStatus::Human]);
        $human->contact->update(['name' => 'João Silva']);

        $this->admin()->getJson('/api/admin/conversations?status=human')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $human->id);

        $this->admin()->getJson('/api/admin/conversations?search=joão')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $human->id);

        $this->admin()->getJson('/api/admin/conversations?search=11 1111')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $bot->id);

        $this->admin()->getJson('/api/admin/conversations?status=nope')->assertUnprocessable();
    }

    public function test_shows_messages_oldest_first_with_author(): void
    {
        $conversation = $this->conversation();
        $first = $this->inbound($conversation, 'oi');
        $botReply = $this->outbound($conversation, 'Olá! Sou o assistente.');
        $botReply->update(['in_reply_to_id' => $first->id]);
        $this->outbound($conversation, 'Aqui é a Ana, do atendimento.');

        $this->admin()->getJson("/api/admin/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'oi')
            ->assertJsonPath('data.messages.0.author', 'customer')
            ->assertJsonPath('data.messages.1.author', 'bot')
            ->assertJsonPath('data.messages.2.author', 'agent');
    }

    public function test_shows_notifications_as_system_messages_and_opt_out(): void
    {
        $conversation = $this->conversation();
        $conversation->contact->update(['opted_out_at' => now()]);
        $conversation->messages()->create([
            'notification_key' => 'order:1:order_feedback',
            'direction' => MessageDirection::Outbound,
            'type' => 'template',
            'body' => 'Seu pedido chegou bem?',
            'status' => MessageStatus::Delivered,
            'payload' => [
                'template' => 'avaliacao_pedido',
                'category' => 'marketing',
                'buttons' => [['label' => '😀 Ótimo', 'payload' => 'x'], ['label' => '😞 Ruim', 'payload' => 'y']],
            ],
        ]);

        $this->admin()->getJson("/api/admin/conversations/{$conversation->id}")
            ->assertJsonPath('data.contact.opted_out', true)
            ->assertJsonPath('data.messages.0.author', 'system')
            ->assertJsonPath('data.messages.0.template.name', 'avaliacao_pedido')
            ->assertJsonPath('data.messages.0.template.buttons', ['😀 Ótimo', '😞 Ruim']);
    }

    public function test_take_over_and_hand_back(): void
    {
        $conversation = $this->conversation();

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/take-over")
            ->assertOk()->assertJson(['status' => 'human']);
        $this->assertSame('assumida no painel', $conversation->fresh()->handoff_reason);

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/hand-back")
            ->assertOk()->assertJson(['status' => 'bot']);
        $this->assertNull($conversation->fresh()->handoff_reason);
    }

    public function test_closed_conversation_rejects_actions(): void
    {
        $conversation = $this->conversation();
        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/close")->assertOk();

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/hand-back")->assertConflict();
        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/messages", ['body' => 'oi'])->assertConflict();
    }

    public function test_agent_message_takes_over_and_is_sent_to_whatsapp(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AGENT1']]])]);
        $conversation = $this->conversation();

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/messages", ['body' => '  Oi, aqui é a Ana!  '])
            ->assertAccepted()
            ->assertJsonPath('data.author', 'agent')
            ->assertJsonPath('data.body', 'Oi, aqui é a Ana!');

        $this->assertSame(ConversationStatus::Human, $conversation->fresh()->status);

        $message = Message::sole();
        $this->assertSame('wamid.AGENT1', $message->wa_message_id);
        $this->assertSame(MessageStatus::Accepted, $message->status);
        Http::assertSent(fn (Request $r) => ($r->data()['text']['body'] ?? null) === 'Oi, aqui é a Ana!'
            && $r->data()['to'] === '5511999990000');
    }

    public function test_agent_message_outside_the_24h_window_is_refused(): void
    {
        Queue::fake();
        $conversation = $this->conversation();
        $conversation->update(['last_inbound_at' => now()->subHours(30)]);

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/messages", ['body' => 'oi'])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'templates'));

        Queue::assertNothingPushed();
        $this->assertSame(0, Message::count());
    }

    public function test_agent_message_requires_a_body(): void
    {
        $conversation = $this->conversation();

        $this->admin()->postJson("/api/admin/conversations/{$conversation->id}/messages", ['body' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_failed_agent_message_job_marks_message_failed(): void
    {
        $conversation = $this->conversation();
        $message = $this->outbound($conversation, 'oi', MessageStatus::Pending);
        $message->update(['wa_message_id' => null]);

        (new SendOutboundMessage($message->id))->failed(new \RuntimeException('Meta down'));

        $this->assertSame(MessageStatus::Failed, $message->fresh()->status);
    }

    public function test_metrics_for_the_last_24h(): void
    {
        $resolved = $this->conversation('5511111111111');
        $this->inbound($resolved, 'oi');
        $this->outbound($resolved, 'Olá!');
        $resolved->update(['last_message_at' => now()]);

        $waiting = $this->conversation('5522222222222');
        $this->inbound($waiting, 'quero falar com alguém');
        $waiting->update(['last_message_at' => now(), 'status' => ConversationStatus::Human, 'handoff_reason' => 'pediu humano']);

        $this->outbound($resolved, 'não chegou', MessageStatus::Failed);

        $this->admin()->getJson('/api/admin/metrics')
            ->assertOk()
            ->assertJson([
                'active_conversations' => 2,
                'waiting_for_human' => 1,
                'resolved_by_bot_rate' => 0.5,
                'messages_received' => 2,
                'messages_sent' => 1,
                'failed_messages' => 1,
            ]);
    }

    private function admin(): static
    {
        return $this->withHeader('Authorization', 'Bearer test-admin-token');
    }
}
