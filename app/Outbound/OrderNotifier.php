<?php

namespace App\Outbound;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\SendOutboundMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Sends an approved template about an order, when the customer allows it.
 *
 * - Only orders placed with "receive updates on WhatsApp" checked.
 * - Never to a number that asked to stop (opt-out).
 * - At most once per order and event (unique notification_key), even if
 *   the status is saved twice or the job is retried.
 */
class OrderNotifier
{
    public function __construct(private readonly TemplateCatalog $catalog) {}

    public function notify(Order $order, string $event): ?Message
    {
        if (! $order->whatsapp_updates) {
            return null;
        }

        $contact = Contact::firstOrCreate(['wa_id' => $order->customer_wa_id], ['name' => $order->customer_name]);

        if ($contact->opted_out_at !== null) {
            Log::info('notification.skipped.opted_out', ['order' => $order->code, 'event' => $event]);

            return null;
        }

        $key = "order:{$order->id}:{$event}";

        if (Message::where('notification_key', $key)->exists()) {
            return null;
        }

        $built = $this->catalog->build($event, [
            'customer_name' => $this->firstName($order->customer_name ?? $contact->name),
            'order_code' => $order->code,
            'eta' => $order->eta_at?->timezone(config('agent.business.timezone'))->format('H:i') ?? 'em breve',
        ], $order->code);

        $conversation = $this->openConversation($contact);

        try {
            $message = $conversation->messages()->create([
                'notification_key' => $key,
                'direction' => MessageDirection::Outbound,
                'type' => 'template',
                'body' => $built['preview'],
                'status' => MessageStatus::Pending,
                'payload' => [
                    'template' => $built['template'],
                    'language' => $built['language'],
                    'category' => $built['category'],
                    'components' => $built['components'],
                    'buttons' => $built['buttons'],
                ],
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $conversation->update(['last_message_at' => now()]);
        SendOutboundMessage::dispatch($message->id);

        return $message;
    }

    private function openConversation(Contact $contact): Conversation
    {
        return $contact->conversations()
            ->whereIn('status', [ConversationStatus::Bot, ConversationStatus::Human])
            ->latest('id')
            ->first()
            ?? $contact->conversations()->create(['status' => ConversationStatus::Bot]);
    }

    private function firstName(?string $name): string
    {
        $first = trim(explode(' ', trim((string) $name))[0] ?? '');

        return $first !== '' ? $first : 'cliente';
    }
}
