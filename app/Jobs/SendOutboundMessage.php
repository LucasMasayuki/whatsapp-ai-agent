<?php

namespace App\Jobs;

use App\Conversations\OutboundSender;
use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a stored outbound message: an agent message from the panel or a
 * template notification.
 */
class SendOutboundMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 30, 120, 300];

    public function __construct(public readonly int $messageId) {}

    public function handle(OutboundSender $sender): void
    {
        $message = Message::find($this->messageId);

        if ($message) {
            $sender->send($message);
        }
    }

    public function failed(?Throwable $e): void
    {
        Message::whereKey($this->messageId)
            ->whereNull('wa_message_id')
            ->update([
                'status' => MessageStatus::Failed,
                'error' => json_encode(['message' => $e?->getMessage()]),
            ]);
    }
}
