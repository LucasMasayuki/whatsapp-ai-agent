<?php

namespace Tests\Concerns;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;

trait BuildsConversations
{
    protected function conversation(string $waId = '5511999990000'): Conversation
    {
        return Contact::firstOrCreate(['wa_id' => $waId], ['name' => 'Maria'])
            ->conversations()
            ->create(['status' => ConversationStatus::Bot, 'last_inbound_at' => now()]);
    }

    protected function inbound(Conversation $conversation, string $body, string $type = 'text'): Message
    {
        return $conversation->messages()->create([
            'wa_message_id' => 'wamid.'.uniqid('', true),
            'direction' => MessageDirection::Inbound,
            'type' => $type,
            'body' => $body,
            'status' => MessageStatus::Received,
        ]);
    }

    protected function outbound(Conversation $conversation, string $body, MessageStatus $status = MessageStatus::Delivered): Message
    {
        return $conversation->messages()->create([
            'wa_message_id' => 'wamid.'.uniqid('', true),
            'direction' => MessageDirection::Outbound,
            'type' => 'text',
            'body' => $body,
            'status' => $status,
        ]);
    }
}
