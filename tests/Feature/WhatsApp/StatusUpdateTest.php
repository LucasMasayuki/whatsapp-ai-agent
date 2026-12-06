<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsWhatsAppPayloads;
use Tests\TestCase;

class StatusUpdateTest extends TestCase
{
    use BuildsWhatsAppPayloads;
    use RefreshDatabase;

    public function test_statuses_move_the_outbound_message_forward(): void
    {
        $message = $this->outbound('wamid.OUT1');

        foreach (['sent', 'delivered', 'read'] as $status) {
            $this->postSignedWebhook($this->statusPayload('wamid.OUT1', $status))->assertOk();
            $this->assertSame($status, $message->fresh()->status->value);
        }
    }

    public function test_out_of_order_status_does_not_move_backwards(): void
    {
        $message = $this->outbound('wamid.OUT1');

        $this->postSignedWebhook($this->statusPayload('wamid.OUT1', 'read'));
        $this->postSignedWebhook($this->statusPayload('wamid.OUT1', 'delivered'));

        $this->assertSame(MessageStatus::Read, $message->fresh()->status);
    }

    public function test_failed_status_stores_meta_errors(): void
    {
        $message = $this->outbound('wamid.OUT1');
        $errors = [['code' => 131026, 'title' => 'Message undeliverable']];

        $this->postSignedWebhook($this->statusPayload('wamid.OUT1', 'failed', $errors));

        $message->refresh();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(131026, $message->error[0]['code']);
    }

    public function test_status_for_unknown_message_is_ignored(): void
    {
        $this->postSignedWebhook($this->statusPayload('wamid.UNKNOWN', 'delivered'))->assertOk();

        $this->assertSame(0, Message::count());
    }

    private function outbound(string $waMessageId): Message
    {
        $conversation = Contact::create(['wa_id' => '5511999990000'])
            ->conversations()->create(['status' => ConversationStatus::Bot]);

        return $conversation->messages()->create([
            'wa_message_id' => $waMessageId,
            'direction' => MessageDirection::Outbound,
            'type' => 'text',
            'body' => 'Oi!',
            'status' => MessageStatus::Accepted,
        ]);
    }
}
