<?php

namespace App\Jobs;

use App\Conversations\InboundCommands;
use App\Conversations\InboundMessageRecorder;
use App\Conversations\StatusRecorder;
use App\WhatsApp\WebhookPayload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly array $payload) {}

    public function handle(InboundMessageRecorder $recorder, StatusRecorder $statuses, InboundCommands $commands): void
    {
        $parsed = WebhookPayload::parse($this->payload);

        foreach ($parsed->messages as $inbound) {
            $message = $recorder->record($inbound);

            // Opt-out, opt-in and button taps are answered by rules, not by the agent.
            if ($message && ! $commands->handle($message)) {
                ReplyToConversation::dispatch($message->id)
                    ->delay(now()->addSeconds(config('agent.debounce_seconds')));
            }
        }

        foreach ($parsed->statuses as $update) {
            $statuses->apply($update);
        }
    }
}
