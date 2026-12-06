<?php

namespace App\Conversations;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\SendOutboundMessage;
use App\Models\Message;
use App\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Messages answered by fixed rules, before (and instead of) the AI agent:
 * opt-out / opt-in and taps on template buttons. Deterministic, free and
 * auditable, which matters for consent and complaints.
 */
class InboundCommands
{
    public const OPTED_OUT = 'Pronto, você não vai mais receber notificações automáticas da pizzaria. Se mudar de ideia, é só mandar *VOLTAR*.';

    public const OPTED_IN = 'Notificações reativadas! Você volta a receber as atualizações dos seus pedidos por aqui. 🍕';

    public const THANKS = [
        'good' => 'Obrigado pela avaliação! 🍕 Ficamos felizes que deu tudo certo.',
        'ok' => 'Obrigado pelo retorno! Vamos usar sua avaliação para melhorar.',
        'bad' => 'Sentimos muito! 😞 Um atendente vai falar com você para entender o que aconteceu.',
    ];

    /**
     * @return bool true when the message was handled and the agent must not answer it
     */
    public function handle(Message $inbound): bool
    {
        $payload = $this->buttonPayload($inbound);
        $text = $this->normalize((string) $inbound->body);

        if ($payload === 'OPT_OUT' || in_array($text, config('whatsapp_templates.opt_out_keywords'), true)) {
            return $this->optOut($inbound);
        }

        if (in_array($text, config('whatsapp_templates.opt_in_keywords'), true)) {
            return $this->optIn($inbound);
        }

        if ($payload !== null && str_starts_with($payload, 'FEEDBACK:')) {
            return $this->feedback($inbound, $payload);
        }

        return false;
    }

    private function optOut(Message $inbound): bool
    {
        $inbound->conversation->contact->update(['opted_out_at' => now()]);
        $this->reply($inbound, self::OPTED_OUT);

        return true;
    }

    private function optIn(Message $inbound): bool
    {
        $inbound->conversation->contact->update(['opted_out_at' => null]);
        $this->reply($inbound, self::OPTED_IN);

        return true;
    }

    /**
     * Payload "FEEDBACK:FD-1042:bad". The order must belong to the number that
     * tapped: a forged payload can't rate someone else's order.
     */
    private function feedback(Message $inbound, string $payload): bool
    {
        [, $code, $rating] = array_pad(explode(':', $payload, 3), 3, null);
        $conversation = $inbound->conversation;

        $order = Order::where('code', $code)
            ->where('customer_wa_id', $conversation->contact->wa_id)
            ->first();

        if (! $order || ! array_key_exists((string) $rating, Order::RATINGS)) {
            return false;
        }

        $order->update(['rating' => $rating, 'rated_at' => now()]);

        if ($rating === 'bad') {
            $conversation->update([
                'status' => ConversationStatus::Human,
                'handoff_reason' => "avaliação ruim do pedido {$order->code}",
            ]);
        }

        $this->reply($inbound, self::THANKS[$rating]);

        return true;
    }

    private function reply(Message $inbound, string $text): void
    {
        try {
            $reply = Message::create([
                'conversation_id' => $inbound->conversation_id,
                'in_reply_to_id' => $inbound->id,
                'direction' => MessageDirection::Outbound,
                'type' => 'text',
                'body' => $text,
                'status' => MessageStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        SendOutboundMessage::dispatch($reply->id);
    }

    private function buttonPayload(Message $inbound): ?string
    {
        $raw = $inbound->payload ?? [];

        return $raw['button']['payload'] ?? $raw['interactive']['button_reply']['id'] ?? null;
    }

    /**
     * "SAIR!", " Sair " and "sáir" all become "sair". Whole-message match only:
     * "quero sair mais cedo" is not an opt-out.
     */
    private function normalize(string $text): string
    {
        return (string) Str::of($text)->ascii()->lower()->replaceMatches('/[^a-z0-9 ]/', '')->squish();
    }
}
