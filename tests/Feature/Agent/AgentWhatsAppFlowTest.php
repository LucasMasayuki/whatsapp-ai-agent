<?php

namespace Tests\Feature\Agent;

use App\Agent\LanguageModel;
use App\Conversations\Responder;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Jobs\ReplyToConversation;
use App\Models\Conversation;
use App\Models\Message;
use App\WhatsApp\WhatsAppClient;
use Database\Seeders\DemoPizzeriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsConversations;
use Tests\Concerns\BuildsWhatsAppPayloads;
use Tests\Fakes\FakeLanguageModel;
use Tests\TestCase;

class AgentWhatsAppFlowTest extends TestCase
{
    use BuildsConversations;
    use BuildsWhatsAppPayloads;
    use RefreshDatabase;

    /** @var list<string> */
    private array $sentTexts = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['agent.driver' => 'claude']);
        $this->seed(DemoPizzeriaSeeder::class);

        Http::fake(['graph.facebook.com/*' => function (Request $request) {
            if (($request->data()['status'] ?? null) === 'read') {
                return Http::response(['success' => true]);
            }

            $this->sentTexts[] = $request->data()['text']['body'];

            return Http::response(['messages' => [['id' => 'wamid.OUT'.count($this->sentTexts)]]]);
        }]);
    }

    public function test_customer_question_is_answered_by_the_agent_on_whatsapp(): void
    {
        $model = $this->fakeModel(
            FakeLanguageModel::tools(['check_delivery_fee' => ['neighborhood' => 'Vila Madalena']]),
            FakeLanguageModel::text('Entregamos sim! Taxa de *R$ 8,00*, cerca de 40 min.'),
        );

        $this->postSignedWebhook($this->textMessagePayload(body: 'vocês entregam na vila madalena?'))->assertOk();

        $this->assertSame(['Entregamos sim! Taxa de *R$ 8,00*, cerca de 40 min.'], $this->sentTexts);
        $this->assertSame('R$ 8,00', $model->toolResultsSentOn(1)[0]['data']['fee']);
        $this->assertSame(
            'Entregamos sim! Taxa de *R$ 8,00*, cerca de 40 min.',
            Message::where('direction', MessageDirection::Outbound)->sole()->body,
        );
    }

    public function test_after_hand_off_the_next_messages_are_not_answered_by_the_bot(): void
    {
        $model = $this->fakeModel(
            FakeLanguageModel::tools(['hand_off_to_human' => ['reason' => 'quer reembolso']]),
            FakeLanguageModel::text('Vou chamar um atendente. 🙂'),
        );

        $this->postSignedWebhook($this->textMessagePayload(id: 'wamid.A', body: 'quero meu dinheiro de volta'));
        $this->postSignedWebhook($this->textMessagePayload(id: 'wamid.B', body: 'alô?'));

        $this->assertSame(['Vou chamar um atendente. 🙂'], $this->sentTexts);
        $this->assertCount(2, $model->calls);
        $this->assertSame(ConversationStatus::Human, Conversation::sole()->status);
    }

    public function test_messages_sent_in_a_row_get_one_answer(): void
    {
        $model = $this->fakeModel(FakeLanguageModel::text('Sim, temos Margherita por R$ 69,00.'));
        $conversation = $this->conversation();
        $first = $this->inbound($conversation, 'oi');
        $second = $this->inbound($conversation, 'tem margherita?');

        // Both jobs run after the debounce delay; the older one steps aside.
        $this->runReplyJob($first);
        $this->runReplyJob($second);

        $this->assertSame(['Sim, temos Margherita por R$ 69,00.'], $this->sentTexts);
        $this->assertCount(1, $model->calls);
        $this->assertSame(
            [['role' => 'user', 'content' => "oi\ntem margherita?"]],
            $model->calls[0]['messages'],
        );
    }

    private function runReplyJob(Message $inbound): void
    {
        (new ReplyToConversation($inbound->id))->handle(app(Responder::class), app(WhatsAppClient::class));
    }

    private function fakeModel(mixed ...$turns): FakeLanguageModel
    {
        $model = new FakeLanguageModel(...$turns);
        $this->app->instance(LanguageModel::class, $model);

        return $model;
    }
}
