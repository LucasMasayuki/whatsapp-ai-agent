<?php

namespace App\Conversations;

use App\Models\Conversation;
use App\Models\Message;

/**
 * Placeholder responder used to validate the end-to-end pipeline
 * (webhook -> queue -> reply -> status) before the AI agent is plugged in.
 */
class EchoResponder implements Responder
{
    public function reply(Conversation $conversation, Message $inbound): ?string
    {
        if ($inbound->type === 'text' && filled($inbound->body)) {
            return "Você disse: {$inbound->body}";
        }

        return "Recebi sua mensagem ({$inbound->type}). Por enquanto só entendo texto.";
    }
}
