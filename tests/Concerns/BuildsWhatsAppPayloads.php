<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Builds webhook bodies in the same shape Meta sends them.
 */
trait BuildsWhatsAppPayloads
{
    protected function webhook(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_ID',
                'changes' => [[
                    'field' => 'messages',
                    'value' => array_merge([
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'display_phone_number' => '15550000000',
                            'phone_number_id' => '1234567890',
                        ],
                    ], $value),
                ]],
            ]],
        ];
    }

    protected function textMessagePayload(
        string $id = 'wamid.IN1',
        string $from = '5511999990000',
        string $body = 'Oi, qual o status do meu pedido?',
        string $name = 'Maria',
    ): array {
        return $this->webhook([
            'contacts' => [['profile' => ['name' => $name], 'wa_id' => $from]],
            'messages' => [[
                'from' => $from,
                'id' => $id,
                'timestamp' => (string) now()->timestamp,
                'type' => 'text',
                'text' => ['body' => $body],
            ]],
        ]);
    }

    protected function statusPayload(string $waMessageId, string $status, ?array $errors = null): array
    {
        return $this->webhook([
            'statuses' => [array_filter([
                'id' => $waMessageId,
                'status' => $status,
                'timestamp' => (string) now()->timestamp,
                'recipient_id' => '5511999990000',
                'errors' => $errors,
            ])],
        ]);
    }

    protected function signature(string $rawBody, ?string $secret = null): string
    {
        return 'sha256='.hash_hmac('sha256', $rawBody, $secret ?? config('whatsapp.app_secret'));
    }

    protected function postSignedWebhook(array $payload): TestResponse
    {
        $raw = json_encode($payload);

        return $this->call(
            'POST',
            route('webhooks.whatsapp.receive'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $this->signature($raw),
            ],
            content: $raw,
        );
    }
}
