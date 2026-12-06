<?php

namespace Tests\Feature\WhatsApp;

use App\Conversations\InboundCommands;
use App\Conversations\InboundMessageRecorder;
use App\Conversations\Responder;
use App\Conversations\StatusRecorder;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Jobs\ProcessWhatsAppWebhook;
use App\Jobs\ReplyToConversation;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\WhatsApp\Exceptions\WhatsAppApiException;
use App\WhatsApp\WhatsAppClient;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsWhatsAppPayloads;
use Tests\TestCase;

class InboundMessageFlowTest extends TestCase
{
    use BuildsWhatsAppPayloads;
    use RefreshDatabase;

    private const MESSAGES_URL = 'https://graph.facebook.com/v23.0/1234567890/messages';

    private int $sentCount = 0;

    public function test_text_message_is_stored_and_answered(): void
    {
        $this->fakeGraphApi();
        $this->postSignedWebhook($this->textMessagePayload(body: 'Olá'))->assertOk();

        $contact = Contact::sole();
        $this->assertSame('5511999990000', $contact->wa_id);
        $this->assertSame('Maria', $contact->name);

        $conversation = Conversation::sole();
        $this->assertSame(ConversationStatus::Bot, $conversation->status);
        $this->assertNotNull($conversation->last_inbound_at);

        $inbound = Message::where('direction', MessageDirection::Inbound)->sole();
        $this->assertSame('wamid.IN1', $inbound->wa_message_id);
        $this->assertSame('Olá', $inbound->body);

        $reply = Message::where('direction', MessageDirection::Outbound)->sole();
        $this->assertSame($inbound->id, $reply->in_reply_to_id);
        $this->assertSame('Você disse: Olá', $reply->body);
        $this->assertSame(MessageStatus::Accepted, $reply->status);
        $this->assertSame('wamid.OUT1', $reply->wa_message_id);

        Http::assertSent(fn (Request $request) => $request->url() === self::MESSAGES_URL
            && $request->hasHeader('Authorization', 'Bearer test-access-token')
            && ($request->data()['to'] ?? null) === '5511999990000'
            && ($request->data()['type'] ?? null) === 'text'
            && ($request->data()['text']['body'] ?? null) === 'Você disse: Olá');

        Http::assertSent(fn (Request $request) => ($request->data()['status'] ?? null) === 'read'
            && ($request->data()['message_id'] ?? null) === 'wamid.IN1');
    }

    public function test_duplicate_webhook_is_stored_and_answered_once(): void
    {
        $this->fakeGraphApi();
        $payload = $this->textMessagePayload();

        $this->postSignedWebhook($payload)->assertOk();
        $this->postSignedWebhook($payload)->assertOk();

        $this->assertSame(1, Message::where('direction', MessageDirection::Inbound)->count());
        $this->assertSame(1, Message::where('direction', MessageDirection::Outbound)->count());
        $this->assertSame(1, $this->sentCount);
    }

    public function test_new_message_reuses_the_open_conversation(): void
    {
        $this->fakeGraphApi();
        $this->postSignedWebhook($this->textMessagePayload(id: 'wamid.IN1'));
        $this->postSignedWebhook($this->textMessagePayload(id: 'wamid.IN2', body: 'Outra pergunta'));

        $this->assertSame(1, Conversation::count());
        $this->assertSame(2, Message::where('direction', MessageDirection::Inbound)->count());
    }

    public function test_bot_stays_quiet_when_a_human_took_over(): void
    {
        $this->fakeGraphApi();
        $contact = Contact::create(['wa_id' => '5511999990000', 'name' => 'Maria']);
        $contact->conversations()->create(['status' => ConversationStatus::Human]);

        $this->postSignedWebhook($this->textMessagePayload())->assertOk();

        $this->assertSame(1, Message::where('direction', MessageDirection::Inbound)->count());
        $this->assertSame(0, Message::where('direction', MessageDirection::Outbound)->count());
        $this->assertSame(0, $this->sentCount);
    }

    public function test_no_free_form_reply_outside_the_service_window(): void
    {
        $this->fakeGraphApi();
        $inbound = $this->storeInbound(lastInboundAt: now()->subHours(25));

        (new ReplyToConversation($inbound->id))->handle(app(Responder::class), app(WhatsAppClient::class));

        $this->assertSame(0, $this->sentCount);
        $this->assertSame(0, Message::where('direction', MessageDirection::Outbound)->count());
    }

    public function test_non_retryable_api_error_marks_the_reply_failed(): void
    {
        Http::fake([self::MESSAGES_URL => fn (Request $request) => ($request->data()['status'] ?? null) === 'read'
            ? Http::response(['success' => true])
            : Http::response(['error' => [
                'message' => 'Re-engagement message',
                'code' => 131047,
            ]], 400)]);

        $this->postSignedWebhook($this->textMessagePayload())->assertOk();

        $reply = Message::where('direction', MessageDirection::Outbound)->sole();
        $this->assertSame(MessageStatus::Failed, $reply->status);
        $this->assertSame(131047, $reply->error['code']);
        $this->assertNull($reply->wa_message_id);
    }

    public function test_retry_after_server_error_resends_the_same_text_without_asking_the_responder_again(): void
    {
        $responder = new class implements Responder
        {
            public int $calls = 0;

            public function reply(Conversation $conversation, Message $inbound): ?string
            {
                $this->calls++;

                return "resposta #{$this->calls}";
            }
        };

        $inbound = $this->storeInbound();
        $job = new ReplyToConversation($inbound->id);

        Http::fake([self::MESSAGES_URL => Http::sequence()
            ->push(['success' => true])                       // mark as read
            ->push(['error' => ['message' => 'boom']], 500)  // send fails
            ->push(['success' => true])                       // mark as read (retry)
            ->push(['messages' => [['id' => 'wamid.RETRY']]]),
        ]);

        try {
            $job->handle($responder, app(WhatsAppClient::class));
            $this->fail('A 500 must bubble up so the queue retries the job.');
        } catch (WhatsAppApiException $e) {
            $this->assertTrue($e->isRetryable());
        }

        $pending = Message::where('in_reply_to_id', $inbound->id)->sole();
        $this->assertSame(MessageStatus::Pending, $pending->status);

        $job->handle($responder, app(WhatsAppClient::class));

        $reply = Message::where('in_reply_to_id', $inbound->id)->sole();
        $this->assertSame(1, $responder->calls);
        $this->assertSame('resposta #1', $reply->body);
        $this->assertSame('wamid.RETRY', $reply->wa_message_id);
        $this->assertSame(MessageStatus::Accepted, $reply->status);
    }

    public function test_reply_already_accepted_is_never_resent(): void
    {
        $this->fakeGraphApi();
        $inbound = $this->storeInbound();

        (new ReplyToConversation($inbound->id))->handle(app(Responder::class), app(WhatsAppClient::class));
        (new ReplyToConversation($inbound->id))->handle(app(Responder::class), app(WhatsAppClient::class));

        $this->assertSame(1, $this->sentCount);
    }

    public function test_mark_as_read_failure_does_not_block_the_reply(): void
    {
        Http::fake([self::MESSAGES_URL => fn (Request $request) => ($request->data()['status'] ?? null) === 'read'
            ? Http::response(['error' => ['message' => 'nope']], 400)
            : Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);

        $this->postSignedWebhook($this->textMessagePayload())->assertOk();

        $this->assertSame(
            MessageStatus::Accepted,
            Message::where('direction', MessageDirection::Outbound)->sole()->status,
        );
    }

    public function test_payload_from_another_object_type_is_ignored(): void
    {
        (new ProcessWhatsAppWebhook(['object' => 'page', 'entry' => []]))
            ->handle(app(InboundMessageRecorder::class), app(StatusRecorder::class), app(InboundCommands::class));

        $this->assertSame(0, Message::count());
    }

    private function fakeGraphApi(): void
    {
        Http::fake([self::MESSAGES_URL => function (Request $request) {
            if (($request->data()['status'] ?? null) === 'read') {
                return Http::response(['success' => true]);
            }

            $this->sentCount++;

            return Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.OUT'.$this->sentCount]],
            ]);
        }]);
    }

    private function storeInbound(?DateTimeInterface $lastInboundAt = null): Message
    {
        $contact = Contact::create(['wa_id' => '5511999990000', 'name' => 'Maria']);
        $conversation = $contact->conversations()->create([
            'status' => ConversationStatus::Bot,
            'last_inbound_at' => $lastInboundAt ?? now(),
        ]);

        return $conversation->messages()->create([
            'wa_message_id' => 'wamid.IN1',
            'direction' => MessageDirection::Inbound,
            'type' => 'text',
            'body' => 'Oi',
            'status' => MessageStatus::Received,
        ]);
    }
}
