<?php

namespace App\Agent;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;

/**
 * Turns the stored WhatsApp conversation into model messages.
 *
 * - Only the last N messages: bounded cost per reply.
 * - Consecutive messages from the same side are merged, so a customer who
 *   sent three messages in a row becomes one user turn.
 * - Failed or still-pending replies never reached the customer: left out.
 */
class ConversationHistory
{
    /**
     * @return list<array{role: string, content: string}>
     */
    public function for(Conversation $conversation, Message $upTo): array
    {
        $messages = $conversation->messages()
            ->where('id', '<=', $upTo->id)
            ->whereNotIn('status', [MessageStatus::Failed, MessageStatus::Pending])
            ->latest('id')
            ->limit(config('agent.history_messages'))
            ->get()
            ->reverse();

        $first = $messages->first();
        $opensWithNotification = $first?->direction === MessageDirection::Outbound && $first->type === 'template';

        $turns = [];

        foreach ($messages as $message) {
            $role = $message->direction === MessageDirection::Inbound ? 'user' : 'assistant';
            $text = $this->text($message);
            $last = array_key_last($turns);

            if ($last !== null && $turns[$last]['role'] === $role) {
                $turns[$last]['content'] .= "\n".$text;
            } else {
                $turns[] = ['role' => $role, 'content' => $text];
            }
        }

        // The model's input must start with the customer.
        if ($turns !== [] && $turns[0]['role'] === 'assistant') {
            $opening = array_shift($turns)['content'];

            // A conversation opened by a notification ("seu pedido saiu...") keeps
            // it as context, so a reply like "valeu, e a nota fiscal?" makes sense.
            // A bot reply cut off by the history window is simply dropped.
            if ($opensWithNotification && $turns !== []) {
                $turns[0]['content'] = "[Mensagem enviada antes pela pizzaria: \"{$opening}\"]\n".$turns[0]['content'];
            }
        }

        return $turns;
    }

    private function text(Message $message): string
    {
        if (filled($message->body)) {
            return $message->body;
        }

        return match ($message->type) {
            'audio' => '[o cliente enviou um áudio]',
            'image' => '[o cliente enviou uma imagem]',
            'sticker' => '[o cliente enviou uma figurinha]',
            default => "[mensagem do tipo {$message->type}]",
        };
    }
}
