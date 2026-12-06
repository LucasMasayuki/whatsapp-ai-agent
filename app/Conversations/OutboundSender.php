<?php

namespace App\Conversations;

use App\Enums\MessageStatus;
use App\Models\Message;
use App\WhatsApp\Exceptions\WhatsAppApiException;
use App\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Log;

/**
 * Sends a stored outbound message (bot reply, agent message or template
 * notification) to WhatsApp.
 *
 * The row exists before the call, so a retry sends the same text, and a
 * message already accepted by Meta is never sent again.
 */
class OutboundSender
{
    public function __construct(private readonly WhatsAppClient $client) {}

    /**
     * @throws WhatsAppApiException when retryable (429/5xx/network): let the queue retry
     */
    public function send(Message $message): void
    {
        if ($message->wa_message_id) {
            return;
        }

        $conversation = $message->conversation()->with('contact')->firstOrFail();

        try {
            $waMessageId = $message->type === 'template'
                ? $this->client->sendTemplate(
                    $conversation->contact->wa_id,
                    $message->payload['template'],
                    $message->payload['language'],
                    $message->payload['components'],
                )
                : $this->client->sendText($conversation->contact->wa_id, $message->body);
        } catch (WhatsAppApiException $e) {
            if ($e->isRetryable()) {
                throw $e;
            }

            $this->markFailed($message, $e);

            return;
        }

        $message->update(['wa_message_id' => $waMessageId, 'status' => MessageStatus::Accepted]);
        $conversation->update(['last_message_at' => now()]);
    }

    private function markFailed(Message $message, WhatsAppApiException $e): void
    {
        $message->update([
            'status' => MessageStatus::Failed,
            'error' => ['http_status' => $e->httpStatus, 'code' => $e->metaCode, 'message' => $e->getMessage()],
        ]);

        Log::warning('whatsapp.send.failed', [
            'message_id' => $message->id,
            'meta_code' => $e->metaCode,
            'error' => $e->getMessage(),
        ]);
    }
}
