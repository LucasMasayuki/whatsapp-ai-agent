<?php

namespace App\Conversations;

use App\Enums\MessageDirection;
use App\Models\Message;
use App\WhatsApp\Data\StatusUpdate;
use Illuminate\Support\Facades\Log;

/**
 * Applies delivery status webhooks (sent, delivered, read, failed) to
 * outbound messages. Out-of-order or repeated statuses are ignored.
 */
class StatusRecorder
{
    public function apply(StatusUpdate $update): void
    {
        $message = Message::where('wa_message_id', $update->waMessageId)
            ->where('direction', MessageDirection::Outbound)
            ->first();

        if (! $message) {
            Log::info('whatsapp.status.unknown_message', ['wa_message_id' => $update->waMessageId]);

            return;
        }

        if (! $message->status->canTransitionTo($update->status)) {
            return;
        }

        $message->update([
            'status' => $update->status,
            'error' => $update->errors ?? $message->error,
        ]);
    }
}
