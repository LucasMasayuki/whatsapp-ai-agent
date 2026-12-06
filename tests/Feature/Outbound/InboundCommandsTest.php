<?php

namespace Tests\Feature\Outbound;

use App\Agent\LanguageModel;
use App\Conversations\InboundCommands;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsWhatsAppPayloads;
use Tests\Fakes\FakeLanguageModel;
use Tests\TestCase;

class InboundCommandsTest extends TestCase
{
    use BuildsWhatsAppPayloads;
    use RefreshDatabase;

    /** @var list<string> */
    private array $sentTexts = [];

    private FakeLanguageModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        // The agent is on: commands must answer instead of it.
        config(['agent.driver' => 'claude']);
        $this->model = new FakeLanguageModel;
        $this->app->instance(LanguageModel::class, $this->model);

        Http::fake(['graph.facebook.com/*' => function (Request $request) {
            if (($request->data()['status'] ?? null) === 'read') {
                return Http::response(['success' => true]);
            }

            $this->sentTexts[] = $request->data()['text']['body'] ?? '[template]';

            return Http::response(['messages' => [['id' => 'wamid.OUT'.count($this->sentTexts)]]]);
        }]);
    }

    public function test_sair_opts_out_without_calling_the_agent(): void
    {
        $this->postSignedWebhook($this->textMessagePayload(body: 'SAIR!'));

        $this->assertNotNull(Contact::sole()->opted_out_at);
        $this->assertSame([InboundCommands::OPTED_OUT], $this->sentTexts);
        $this->assertSame([], $this->model->calls);
    }

    public function test_opt_out_button_on_a_template(): void
    {
        $this->postSignedWebhook($this->buttonPayload('Parar notificações', 'OPT_OUT'));

        $this->assertNotNull(Contact::sole()->opted_out_at);
    }

    public function test_voltar_opts_back_in(): void
    {
        Contact::create(['wa_id' => '5511999990000', 'opted_out_at' => now()]);

        $this->postSignedWebhook($this->textMessagePayload(body: 'voltar'));

        $this->assertNull(Contact::sole()->opted_out_at);
        $this->assertSame([InboundCommands::OPTED_IN], $this->sentTexts);
    }

    public function test_keyword_inside_a_sentence_is_not_an_opt_out(): void
    {
        $this->model = new FakeLanguageModel(FakeLanguageModel::text('Abrimos às 18h!'));
        $this->app->instance(LanguageModel::class, $this->model);

        $this->postSignedWebhook($this->textMessagePayload(body: 'quero sair mais cedo, que horas abrem?'));

        $this->assertNull(Contact::sole()->opted_out_at);
        $this->assertSame(['Abrimos às 18h!'], $this->sentTexts);
    }

    public function test_good_feedback_is_stored_and_thanked(): void
    {
        $order = $this->order();

        $this->postSignedWebhook($this->buttonPayload('😀 Ótimo', 'FEEDBACK:FD-1042:good'));

        $order->refresh();
        $this->assertSame('good', $order->rating);
        $this->assertNotNull($order->rated_at);
        $this->assertSame([InboundCommands::THANKS['good']], $this->sentTexts);
        $this->assertSame(ConversationStatus::Bot, Conversation::sole()->status);
        $this->assertSame([], $this->model->calls);
    }

    public function test_bad_feedback_goes_straight_to_a_human(): void
    {
        $this->order();

        $this->postSignedWebhook($this->buttonPayload('😞 Ruim', 'FEEDBACK:FD-1042:bad'));

        $conversation = Conversation::sole();
        $this->assertSame(ConversationStatus::Human, $conversation->status);
        $this->assertSame('avaliação ruim do pedido FD-1042', $conversation->handoff_reason);
        $this->assertSame([InboundCommands::THANKS['bad']], $this->sentTexts);
    }

    public function test_feedback_for_someone_elses_order_is_ignored(): void
    {
        $this->order(waId: '5521888880000');
        $this->model = new FakeLanguageModel(FakeLanguageModel::text('Como posso ajudar?'));
        $this->app->instance(LanguageModel::class, $this->model);

        $this->postSignedWebhook($this->buttonPayload('😞 Ruim', 'FEEDBACK:FD-1042:bad'));

        $this->assertNull(Order::sole()->rating);
        $this->assertSame(ConversationStatus::Bot, Conversation::sole()->status);
        $this->assertCount(1, $this->model->calls);
    }

    public function test_reply_to_a_notification_reaches_the_agent_with_the_notification_as_context(): void
    {
        $this->order(optIn: true);   // sends "Recebemos seu pedido..."
        $this->model = new FakeLanguageModel(FakeLanguageModel::text('A nota vai junto com o pedido.'));
        $this->app->instance(LanguageModel::class, $this->model);
        $this->sentTexts = [];

        $this->postSignedWebhook($this->textMessagePayload(body: 'valeu! e a nota fiscal?'));

        $userTurn = $this->model->calls[0]['messages'][0];
        $this->assertSame('user', $userTurn['role']);
        $this->assertStringStartsWith('[Mensagem enviada antes pela pizzaria: "Oi, Maria! Recebemos seu pedido *FD-1042*', $userTurn['content']);
        $this->assertStringEndsWith('valeu! e a nota fiscal?', $userTurn['content']);
        $this->assertSame(['A nota vai junto com o pedido.'], $this->sentTexts);
        $this->assertSame(1, Conversation::count());
        $this->assertSame(2, Message::where('direction', MessageDirection::Outbound)->count());
    }

    private function buttonPayload(string $text, string $payload): array
    {
        return $this->webhook([
            'contacts' => [['profile' => ['name' => 'Maria'], 'wa_id' => '5511999990000']],
            'messages' => [[
                'from' => '5511999990000',
                'id' => 'wamid.BTN'.uniqid(),
                'timestamp' => (string) now()->timestamp,
                'type' => 'button',
                'button' => ['text' => $text, 'payload' => $payload],
            ]],
        ]);
    }

    private function order(string $waId = '5511999990000', bool $optIn = false): Order
    {
        return Order::create([
            'code' => 'FD-1042',
            'customer_wa_id' => $waId,
            'customer_name' => 'Maria Souza',
            'whatsapp_updates' => $optIn,
            'status' => 'received',
            'items' => ['1x Margherita'],
            'total_cents' => 6900,
            'placed_at' => now(),
            'eta_at' => now()->addMinutes(40),
        ]);
    }
}
