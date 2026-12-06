<?php

namespace Tests\Feature\Agent;

use App\Agent\AgentResponder;
use App\Agent\Exceptions\LanguageModelUnavailable;
use App\Agent\LanguageModel;
use App\Agent\Tools\GetMenu;
use App\Enums\ConversationStatus;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Order;
use Database\Seeders\DemoPizzeriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\BuildsConversations;
use Tests\Fakes\FakeLanguageModel;
use Tests\TestCase;

class AgentResponderTest extends TestCase
{
    use BuildsConversations;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoPizzeriaSeeder::class);
    }

    public function test_returns_the_model_answer(): void
    {
        $model = $this->fakeModel(FakeLanguageModel::text('Olá! Como posso ajudar?'));
        $conversation = $this->conversation();
        $inbound = $this->inbound($conversation, 'oi');

        $reply = $this->agent()->reply($conversation, $inbound);

        $this->assertSame('Olá! Como posso ajudar?', $reply);
        $this->assertSame([['role' => 'user', 'content' => 'oi']], $model->calls[0]['messages']);
        $this->assertStringContainsString('Pizzaria Forno Demo', $model->calls[0]['system']);
        $this->assertEqualsCanonicalizing(
            ['get_menu', 'check_delivery_fee', 'look_up_order', 'check_opening_hours', 'hand_off_to_human'],
            array_column($model->calls[0]['tools'], 'name'),
        );
    }

    public function test_runs_a_tool_and_sends_the_result_back(): void
    {
        $conversation = $this->conversation();
        Order::create([
            'code' => 'FD-1042', 'customer_wa_id' => '5511999990000', 'status' => 'out_for_delivery',
            'items' => ['1x Calabresa'], 'total_cents' => 6900, 'placed_at' => now()->subMinutes(30),
            'eta_at' => now()->addMinutes(10),
        ]);

        $model = $this->fakeModel(
            FakeLanguageModel::tools(['look_up_order' => ['order_code' => 'fd-1042']]),
            FakeLanguageModel::text('Seu pedido FD-1042 saiu para entrega!'),
        );

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'cadê meu pedido FD-1042?'));

        $this->assertSame('Seu pedido FD-1042 saiu para entrega!', $reply);
        $this->assertCount(2, $model->calls);

        $second = $model->calls[1]['messages'];
        $this->assertSame('assistant', $second[1]['role']);
        $this->assertSame('tool_use', $second[1]['content'][0]['type']);

        [$result] = $model->toolResultsSentOn(1);
        $this->assertSame('toolu_1_look_up_order', $result['toolUseID']);
        $this->assertFalse($result['isError']);
        $this->assertTrue($result['data']['found']);
        $this->assertSame('Saiu para entrega', $result['data']['status']);
        $this->assertSame('R$ 69,00', $result['data']['total']);
    }

    public function test_several_tool_calls_in_one_turn_return_together(): void
    {
        $model = $this->fakeModel(
            FakeLanguageModel::tools([
                'get_menu' => ['category' => 'bebida'],
                'check_delivery_fee' => ['neighborhood' => 'pinheiros'],
            ]),
            FakeLanguageModel::text('Temos bebidas e entregamos em Pinheiros.'),
        );
        $conversation = $this->conversation();

        $this->agent()->reply($conversation, $this->inbound($conversation, 'quais bebidas? entregam em pinheiros?'));

        $results = $model->toolResultsSentOn(1);
        $this->assertCount(2, $results);
        $this->assertSame('R$ 8,00', $results[1]['data']['fee']);
        $this->assertSame(['bebida'], array_unique(array_column($results[0]['data']['items'], 'category')));
    }

    public function test_hand_off_tool_pauses_the_bot(): void
    {
        $this->fakeModel(
            FakeLanguageModel::tools(['hand_off_to_human' => ['reason' => 'pizza chegou fria']]),
            FakeLanguageModel::text('Sinto muito! Um atendente vai falar com você.'),
        );
        $conversation = $this->conversation();

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'a pizza chegou fria'));

        $this->assertSame('Sinto muito! Um atendente vai falar com você.', $reply);
        $conversation->refresh();
        $this->assertSame(ConversationStatus::Human, $conversation->status);
        $this->assertSame('pizza chegou fria', $conversation->handoff_reason);
    }

    public function test_refusal_hands_off_with_a_safe_message(): void
    {
        $this->fakeModel(FakeLanguageModel::refusal());
        $conversation = $this->conversation();

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, '...'));

        $this->assertSame(AgentResponder::FALLBACK_HANDOFF, $reply);
        $this->assertSame(ConversationStatus::Human, $conversation->fresh()->status);
    }

    public function test_unavailable_model_hands_off_instead_of_leaving_the_customer_waiting(): void
    {
        $this->fakeModel(fn () => throw new LanguageModelUnavailable('invalid x-api-key'));
        $conversation = $this->conversation();

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'oi'));

        $this->assertSame(AgentResponder::FALLBACK_HANDOFF, $reply);
        $this->assertSame('assistente indisponível', $conversation->fresh()->handoff_reason);
    }

    public function test_transient_model_errors_bubble_up_so_the_queue_retries(): void
    {
        $this->fakeModel(fn () => throw new RuntimeException('overloaded'));
        $conversation = $this->conversation();

        $this->expectException(RuntimeException::class);

        $this->agent()->reply($conversation, $this->inbound($conversation, 'oi'));
    }

    public function test_stops_after_the_tool_iteration_limit(): void
    {
        config(['agent.max_tool_iterations' => 2]);
        $model = $this->fakeModel(
            FakeLanguageModel::tools(['get_menu' => []]),
            FakeLanguageModel::tools(['get_menu' => []]),
            FakeLanguageModel::text('nunca chega aqui'),
        );
        $conversation = $this->conversation();

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'cardápio'));

        $this->assertSame(AgentResponder::FALLBACK_HANDOFF, $reply);
        $this->assertCount(2, $model->calls);
        $this->assertSame(ConversationStatus::Human, $conversation->fresh()->status);
    }

    public function test_unknown_tool_returns_an_error_result_and_the_loop_continues(): void
    {
        $model = $this->fakeModel(
            FakeLanguageModel::tools(['place_order' => ['items' => ['pizza']]]),
            FakeLanguageModel::text('Pedidos são feitos pelo site.'),
        );
        $conversation = $this->conversation();

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'quero pedir'));

        $this->assertSame('Pedidos são feitos pelo site.', $reply);
        $this->assertTrue($model->toolResultsSentOn(1)[0]['isError']);
    }

    public function test_tool_exception_becomes_an_error_result(): void
    {
        $this->app->instance(GetMenu::class, new class extends GetMenu
        {
            public function run(array $input, Conversation $conversation): array
            {
                throw new RuntimeException('database down');
            }
        });
        $model = $this->fakeModel(
            FakeLanguageModel::tools(['get_menu' => []]),
            FakeLanguageModel::text('Estou com dificuldade para ver o cardápio agora.'),
        );
        $conversation = $this->conversation();

        $this->agent()->reply($conversation, $this->inbound($conversation, 'cardápio'));

        $result = $model->toolResultsSentOn(1)[0];
        $this->assertTrue($result['isError']);
        $this->assertArrayHasKey('error', $result['data']);
    }

    public function test_daily_reply_limit_hands_off_without_calling_the_model(): void
    {
        config(['agent.max_replies_per_conversation_per_day' => 2]);
        $model = $this->fakeModel();
        $conversation = $this->conversation();
        $this->outbound($conversation, 'resposta 1');
        $this->outbound($conversation, 'resposta 2', MessageStatus::Read);

        $reply = $this->agent()->reply($conversation, $this->inbound($conversation, 'mais uma'));

        $this->assertSame(AgentResponder::FALLBACK_LIMIT, $reply);
        $this->assertSame([], $model->calls);
    }

    private function fakeModel(mixed ...$turns): FakeLanguageModel
    {
        $model = new FakeLanguageModel(...$turns);
        $this->app->instance(LanguageModel::class, $model);

        return $model;
    }

    private function agent(): AgentResponder
    {
        return $this->app->make(AgentResponder::class);
    }
}
