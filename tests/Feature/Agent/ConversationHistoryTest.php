<?php

namespace Tests\Feature\Agent;

use App\Agent\ConversationHistory;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsConversations;
use Tests\TestCase;

class ConversationHistoryTest extends TestCase
{
    use BuildsConversations;
    use RefreshDatabase;

    public function test_merges_consecutive_messages_from_the_customer(): void
    {
        $conversation = $this->conversation();
        $this->inbound($conversation, 'oi');
        $this->outbound($conversation, 'Olá! Como posso ajudar?');
        $this->inbound($conversation, 'vocês entregam');
        $last = $this->inbound($conversation, 'em pinheiros?');

        $this->assertSame([
            ['role' => 'user', 'content' => 'oi'],
            ['role' => 'assistant', 'content' => 'Olá! Como posso ajudar?'],
            ['role' => 'user', 'content' => "vocês entregam\nem pinheiros?"],
        ], (new ConversationHistory)->for($conversation, $last));
    }

    public function test_leaves_out_replies_that_never_reached_the_customer(): void
    {
        $conversation = $this->conversation();
        $this->inbound($conversation, 'oi');
        $this->outbound($conversation, 'falhou', MessageStatus::Failed);
        $this->outbound($conversation, 'pendente', MessageStatus::Pending);
        $last = $this->inbound($conversation, 'alô?');

        $this->assertSame(
            [['role' => 'user', 'content' => "oi\nalô?"]],
            (new ConversationHistory)->for($conversation, $last),
        );
    }

    public function test_keeps_only_the_last_messages_and_starts_with_the_customer(): void
    {
        config(['agent.history_messages' => 3]);
        $conversation = $this->conversation();
        $this->inbound($conversation, 'mensagem antiga');
        $this->outbound($conversation, 'resposta antiga');
        $this->outbound($conversation, 'outra resposta');
        $this->inbound($conversation, 'pergunta nova');
        $last = $this->inbound($conversation, 'complemento');

        $history = (new ConversationHistory)->for($conversation, $last);

        $this->assertSame('user', $history[0]['role']);
        $this->assertSame([['role' => 'user', 'content' => "pergunta nova\ncomplemento"]], $history);
    }

    public function test_conversation_opened_by_a_notification_keeps_it_as_context(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => 'template',
            'body' => 'Seu pedido FD-1 saiu para entrega.',
            'status' => MessageStatus::Read,
            'notification_key' => 'order:1:order_out_for_delivery',
        ]);
        $last = $this->inbound($conversation, 'oba! quanto tempo?');

        $this->assertSame([[
            'role' => 'user',
            'content' => "[Mensagem enviada antes pela pizzaria: \"Seu pedido FD-1 saiu para entrega.\"]\noba! quanto tempo?",
        ]], (new ConversationHistory)->for($conversation, $last));
    }

    public function test_describes_media_without_text(): void
    {
        $conversation = $this->conversation();
        $last = $this->inbound($conversation, '', 'audio');

        $this->assertSame(
            [['role' => 'user', 'content' => '[o cliente enviou um áudio]']],
            (new ConversationHistory)->for($conversation, $last),
        );
    }
}
