<?php

namespace App\WhatsApp;

use App\WhatsApp\Exceptions\WhatsAppApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the WhatsApp Cloud API (Graph API /messages endpoint).
 */
class WhatsAppClient
{
    public function __construct(
        private readonly string $graphUrl,
        private readonly string $graphVersion,
        private readonly string $phoneNumberId,
        private readonly string $accessToken,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            graphUrl: rtrim((string) config('whatsapp.graph_url'), '/'),
            graphVersion: (string) config('whatsapp.graph_version'),
            phoneNumberId: (string) config('whatsapp.phone_number_id'),
            accessToken: (string) config('whatsapp.access_token'),
        );
    }

    /**
     * @return string Meta's message id (wamid...), used to match status webhooks.
     */
    public function sendText(string $to, string $body): string
    {
        $response = $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ]);

        return (string) ($response['messages'][0]['id']
            ?? throw new WhatsAppApiException(200, null, 'WhatsApp API response without message id', $response));
    }

    /**
     * Approved template: the only kind of message allowed outside the 24h window.
     *
     * @param  list<array>  $components  body parameters and quick-reply button payloads
     */
    public function sendTemplate(string $to, string $name, string $language, array $components): string
    {
        $response = $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $name,
                'language' => ['code' => $language],
                'components' => $components,
            ],
        ]);

        return (string) ($response['messages'][0]['id']
            ?? throw new WhatsAppApiException(200, null, 'WhatsApp API response without message id', $response));
    }

    /**
     * Blue ticks for the customer: tells them the message was seen.
     */
    public function markAsRead(string $waMessageId): void
    {
        $this->post([
            'messaging_product' => 'whatsapp',
            'status' => 'read',
            'message_id' => $waMessageId,
        ]);
    }

    private function post(array $payload): array
    {
        $url = "{$this->graphUrl}/{$this->graphVersion}/{$this->phoneNumberId}/messages";

        try {
            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->timeout(10)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new WhatsAppApiException(0, null, 'WhatsApp API unreachable: '.$e->getMessage());
        }

        if ($response->failed()) {
            throw WhatsAppApiException::fromResponse($response->status(), $response->json() ?? []);
        }

        return $response->json() ?? [];
    }
}
