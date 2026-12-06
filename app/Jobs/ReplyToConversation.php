<?php

namespace App\Jobs;

use App\Conversations\OutboundSender;
use App\Conversations\Responder;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\WhatsApp\Exceptions\WhatsAppApiException;
use App\WhatsApp\WhatsAppClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Answers one inbound message, at most once.
 *
 * The reply row is stored (status pending, unique in_reply_to_id) before
 * calling Meta. A retry reuses that row and its text: the responder (an LLM,
 * later) is not called twice, and a reply already accepted is never resent.
 */
class ReplyToConversation implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 30, 120, 300];

    public function __construct(public readonly int $inboundMessageId) {}

    public function handle(Responder $responder, WhatsAppClient $client): void
    {
        $inbound = Message::with('conversation.contact')->find($this->inboundMessageId);

        if (! $inbound || $inbound->direction !== MessageDirection::Inbound) {
            return;
        }

        $conversation = $inbound->conversation;

        if (! $conversation->botIsActive()) {
            return;
        }

        if ($this->newerInboundExists($inbound)) {
            // Debounce: the job of the latest message answers all of them.
            return;
        }

        if (! $conversation->isWithinServiceWindow()) {
            Log::info('whatsapp.reply.outside_service_window', ['conversation_id' => $conversation->id]);

            return;
        }

        $reply = Message::where('in_reply_to_id', $inbound->id)->first();

        if ($reply?->wa_message_id) {
            return;
        }

        if (! $reply) {
            $text = $responder->reply($conversation, $inbound);

            if (blank($text)) {
                return;
            }

            $reply = $this->storePendingReply($inbound, $text);
        }

        $this->markAsRead($client, $inbound);

        app(OutboundSender::class)->send($reply);
    }

    public function failed(?Throwable $e): void
    {
        Message::where('in_reply_to_id', $this->inboundMessageId)
            ->whereNull('wa_message_id')
            ->update([
                'status' => MessageStatus::Failed,
                'error' => json_encode(['message' => $e?->getMessage()]),
            ]);
    }

    private function newerInboundExists(Message $inbound): bool
    {
        return Message::where('conversation_id', $inbound->conversation_id)
            ->where('direction', MessageDirection::Inbound)
            ->where('id', '>', $inbound->id)
            ->exists();
    }

    private function storePendingReply(Message $inbound, string $text): Message
    {
        try {
            return Message::create([
                'conversation_id' => $inbound->conversation_id,
                'in_reply_to_id' => $inbound->id,
                'direction' => MessageDirection::Outbound,
                'type' => 'text',
                'body' => $text,
                'status' => MessageStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent run stored it first: reuse that one.
            return Message::where('in_reply_to_id', $inbound->id)->firstOrFail();
        }
    }

    private function markAsRead(WhatsAppClient $client, Message $inbound): void
    {
        if (! config('whatsapp.mark_as_read')) {
            return;
        }

        try {
            $client->markAsRead($inbound->wa_message_id);
        } catch (WhatsAppApiException $e) {
            // Cosmetic for the customer: never block the reply for it.
            Log::notice('whatsapp.mark_as_read.failed', ['error' => $e->getMessage()]);
        }
    }
}
