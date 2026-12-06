<?php

namespace App\WhatsApp;

use App\Enums\MessageStatus;
use App\WhatsApp\Data\InboundMessage;
use App\WhatsApp\Data\StatusUpdate;
use Carbon\CarbonImmutable;

/**
 * Turns Meta's nested webhook body (entry[].changes[].value) into flat,
 * typed messages and status updates. Unknown shapes are skipped, never fatal:
 * Meta adds fields and event types over time.
 */
final class WebhookPayload
{
    /** @var list<InboundMessage> */
    public array $messages = [];

    /** @var list<StatusUpdate> */
    public array $statuses = [];

    public static function parse(array $payload): self
    {
        $parsed = new self;

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return $parsed;
        }

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? [];
                $names = self::contactNames($value['contacts'] ?? []);

                foreach ($value['messages'] ?? [] as $message) {
                    if ($inbound = self::message($message, $names)) {
                        $parsed->messages[] = $inbound;
                    }
                }

                foreach ($value['statuses'] ?? [] as $status) {
                    if ($update = self::status($status)) {
                        $parsed->statuses[] = $update;
                    }
                }
            }
        }

        return $parsed;
    }

    /** @return array<string, string> wa_id => profile name */
    private static function contactNames(array $contacts): array
    {
        $names = [];

        foreach ($contacts as $contact) {
            if (isset($contact['wa_id'], $contact['profile']['name'])) {
                $names[$contact['wa_id']] = $contact['profile']['name'];
            }
        }

        return $names;
    }

    private static function message(array $message, array $names): ?InboundMessage
    {
        if (! isset($message['id'], $message['from'], $message['type'])) {
            return null;
        }

        $type = $message['type'];

        return new InboundMessage(
            waMessageId: $message['id'],
            from: $message['from'],
            contactName: $names[$message['from']] ?? null,
            type: $type,
            body: self::body($type, $message),
            timestamp: self::timestamp($message['timestamp'] ?? null),
            raw: $message,
        );
    }

    /**
     * Readable text for each message type, used by the agent and the panel.
     */
    private static function body(string $type, array $message): ?string
    {
        return match ($type) {
            'text' => $message['text']['body'] ?? null,
            'interactive' => $message['interactive']['button_reply']['title']
                ?? $message['interactive']['list_reply']['title']
                ?? null,
            'button' => $message['button']['text'] ?? null,
            'image', 'video', 'document' => $message[$type]['caption'] ?? null,
            'location' => isset($message['location'])
                ? trim(($message['location']['name'] ?? '').' '.($message['location']['latitude'] ?? '').','.($message['location']['longitude'] ?? ''))
                : null,
            default => null,
        };
    }

    private static function status(array $status): ?StatusUpdate
    {
        $mapped = MessageStatus::tryFrom($status['status'] ?? '');

        if (! isset($status['id']) || ! in_array($mapped, [
            MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read, MessageStatus::Failed,
        ], true)) {
            return null;
        }

        return new StatusUpdate(
            waMessageId: $status['id'],
            status: $mapped,
            timestamp: self::timestamp($status['timestamp'] ?? null),
            errors: $status['errors'] ?? null,
        );
    }

    private static function timestamp(int|string|null $unix): CarbonImmutable
    {
        return is_numeric($unix)
            ? CarbonImmutable::createFromTimestamp((int) $unix)
            : CarbonImmutable::now();
    }
}
