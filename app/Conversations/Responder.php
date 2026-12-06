<?php

namespace App\Conversations;

use App\Models\Conversation;
use App\Models\Message;

/**
 * Decides what to answer to an inbound message.
 *
 * The transport (webhook, queue, idempotent send) doesn't care who answers:
 * a fixed flow, an LLM agent or a hybrid all plug in here.
 */
interface Responder
{
    /**
     * @return string|null Text to send, or null to stay silent.
     */
    public function reply(Conversation $conversation, Message $inbound): ?string;
}
