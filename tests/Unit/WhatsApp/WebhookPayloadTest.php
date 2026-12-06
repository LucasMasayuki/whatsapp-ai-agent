<?php

namespace Tests\Unit\WhatsApp;

use App\Enums\MessageStatus;
use App\WhatsApp\WebhookPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WebhookPayloadTest extends TestCase
{
    public function test_ignores_payloads_that_are_not_whatsapp(): void
    {
        $parsed = WebhookPayload::parse(['object' => 'instagram', 'entry' => [['changes' => []]]]);

        $this->assertSame([], $parsed->messages);
        $this->assertSame([], $parsed->statuses);
    }

    #[DataProvider('messageTypes')]
    public function test_extracts_readable_body_per_message_type(array $message, string $type, ?string $body): void
    {
        $parsed = WebhookPayload::parse($this->payload(['messages' => [array_merge([
            'from' => '5511999990000',
            'id' => 'wamid.X',
            'timestamp' => '1764900000',
        ], $message)]]));

        $this->assertCount(1, $parsed->messages);
        $this->assertSame($type, $parsed->messages[0]->type);
        $this->assertSame($body, $parsed->messages[0]->body);
        $this->assertSame(1764900000, $parsed->messages[0]->timestamp->timestamp);
    }

    public static function messageTypes(): array
    {
        return [
            'text' => [['type' => 'text', 'text' => ['body' => 'oi']], 'text', 'oi'],
            'button reply' => [['type' => 'interactive', 'interactive' => [
                'type' => 'button_reply', 'button_reply' => ['id' => 'yes', 'title' => 'Sim'],
            ]], 'interactive', 'Sim'],
            'list reply' => [['type' => 'interactive', 'interactive' => [
                'type' => 'list_reply', 'list_reply' => ['id' => 'slot-1', 'title' => 'Amanhã 10h'],
            ]], 'interactive', 'Amanhã 10h'],
            'template quick reply' => [['type' => 'button', 'button' => ['text' => 'Confirmar']], 'button', 'Confirmar'],
            'image with caption' => [['type' => 'image', 'image' => ['id' => 'm1', 'caption' => 'comprovante']], 'image', 'comprovante'],
            'audio' => [['type' => 'audio', 'audio' => ['id' => 'm2']], 'audio', null],
            'unknown type' => [['type' => 'reaction', 'reaction' => ['emoji' => '👍']], 'reaction', null],
        ];
    }

    public function test_attaches_contact_profile_name(): void
    {
        $parsed = WebhookPayload::parse($this->payload([
            'contacts' => [['profile' => ['name' => 'João'], 'wa_id' => '5511888880000']],
            'messages' => [['from' => '5511888880000', 'id' => 'wamid.A', 'type' => 'text', 'text' => ['body' => 'oi']]],
        ]));

        $this->assertSame('João', $parsed->messages[0]->contactName);
    }

    public function test_skips_malformed_messages(): void
    {
        $parsed = WebhookPayload::parse($this->payload(['messages' => [['type' => 'text']]]));

        $this->assertSame([], $parsed->messages);
    }

    public function test_maps_known_statuses_and_skips_unknown_ones(): void
    {
        $parsed = WebhookPayload::parse($this->payload(['statuses' => [
            ['id' => 'wamid.1', 'status' => 'delivered', 'timestamp' => '1764900000'],
            ['id' => 'wamid.2', 'status' => 'failed', 'errors' => [['code' => 131026]]],
            ['id' => 'wamid.3', 'status' => 'deleted'],
        ]]));

        $this->assertCount(2, $parsed->statuses);
        $this->assertSame(MessageStatus::Delivered, $parsed->statuses[0]->status);
        $this->assertSame(MessageStatus::Failed, $parsed->statuses[1]->status);
        $this->assertSame(131026, $parsed->statuses[1]->errors[0]['code']);
    }

    private function payload(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => 'WABA', 'changes' => [['field' => 'messages', 'value' => $value]]]],
        ];
    }
}
