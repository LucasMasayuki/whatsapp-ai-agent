<?php

namespace App\Conversations;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\WhatsApp\Data\InboundMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Persists an inbound message exactly once.
 *
 * Meta delivers webhooks at least once, so the same message can arrive
 * twice, even concurrently. The unique index on wa_message_id is the source
 * of truth; the exists() check only avoids the common-case exception.
 */
class InboundMessageRecorder
{
    /**
     * @return Message|null The new message, or null if it was a duplicate.
     */
    public function record(InboundMessage $inbound): ?Message
    {
        if (Message::where('wa_message_id', $inbound->waMessageId)->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($inbound) {
                $contact = $this->contact($inbound);
                $conversation = $this->openConversation($contact);

                $message = $conversation->messages()->create([
                    'wa_message_id' => $inbound->waMessageId,
                    'direction' => MessageDirection::Inbound,
                    'type' => $inbound->type,
                    'body' => $inbound->body,
                    'status' => MessageStatus::Received,
                    'payload' => $inbound->raw,
                    'wa_timestamp' => $inbound->timestamp,
                ]);

                $conversation->update([
                    'last_inbound_at' => $inbound->timestamp,
                    'last_message_at' => now(),
                ]);

                return $message;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function contact(InboundMessage $inbound): Contact
    {
        $contact = Contact::createOrFirst(
            ['wa_id' => $inbound->from],
            ['name' => $inbound->contactName],
        );

        if ($inbound->contactName && $contact->name !== $inbound->contactName) {
            $contact->update(['name' => $inbound->contactName]);
        }

        return $contact;
    }

    private function openConversation(Contact $contact): Conversation
    {
        return $contact->conversations()
            ->whereIn('status', [ConversationStatus::Bot, ConversationStatus::Human])
            ->latest('id')
            ->first()
            ?? $contact->conversations()->create(['status' => ConversationStatus::Bot]);
    }
}
