<?php

namespace Tests\Feature\Agent;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Agent\ClaudeLanguageModel;
use App\Agent\Exceptions\LanguageModelUnavailable;
use App\Agent\Tools\GetMenu;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * Exercises the real Anthropic SDK with the HTTP layer swapped for canned
 * responses: checks the request we send and how the response is read,
 * without an API key or network.
 */
class ClaudeLanguageModelTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $sent = [];

    public function test_sends_cached_system_prompt_tools_effort_and_refusal_fallback(): void
    {
        $model = $this->model([$this->apiResponse([['type' => 'text', 'text' => 'Olá!']])]);

        $turn = $model->complete('Você é o assistente.', [['role' => 'user', 'content' => 'oi']], [(new GetMenu)->definition()]);

        $request = $this->sent[0]['request'];
        $body = json_decode((string) $request->getBody(), true);

        $this->assertStringEndsWith('/v1/messages', $request->getUri()->getPath());
        $this->assertSame('Bearer test-key', $request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));

        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame(['effort' => 'low'], $body['output_config']);
        $this->assertSame(['type' => 'ephemeral'], $body['system'][0]['cache_control']);
        $this->assertSame('get_menu', $body['tools'][0]['name']);
        $this->assertArrayHasKey('input_schema', $body['tools'][0]);
        $this->assertTrue($body['tools'][0]['strict']);
        $this->assertArrayNotHasKey('thinking', $body);

        $this->assertSame('end_turn', $turn->stopReason);
        $this->assertSame('Olá!', $turn->text);
        $this->assertSame([], $turn->toolCalls);
        $this->assertSame(['input' => 120, 'output' => 8, 'cache_read' => 100, 'cache_write' => 0], $turn->usage);
    }

    public function test_reads_tool_calls(): void
    {
        $model = $this->model([$this->apiResponse([
            ['type' => 'text', 'text' => 'Vou verificar.'],
            ['type' => 'tool_use', 'id' => 'toolu_01', 'name' => 'look_up_order', 'input' => ['order_code' => 'FD-1']],
        ], stopReason: 'tool_use')]);

        $turn = $model->complete('s', [['role' => 'user', 'content' => 'pedido?']], []);

        $this->assertTrue($turn->wantsTools());
        $this->assertSame('toolu_01', $turn->toolCalls[0]->id);
        $this->assertSame('look_up_order', $turn->toolCalls[0]->name);
        $this->assertSame(['order_code' => 'FD-1'], $turn->toolCalls[0]->input);
        $this->assertCount(2, $turn->assistantContent);
    }

    public function test_tool_result_round_trip_is_serialized_for_the_api(): void
    {
        $model = $this->model([
            $this->apiResponse([['type' => 'tool_use', 'id' => 'toolu_01', 'name' => 'get_menu', 'input' => []]], stopReason: 'tool_use'),
            $this->apiResponse([['type' => 'text', 'text' => 'Temos Margherita.']]),
        ]);

        $first = $model->complete('s', [['role' => 'user', 'content' => 'cardápio']], []);
        $model->complete('s', [
            ['role' => 'user', 'content' => 'cardápio'],
            ['role' => 'assistant', 'content' => $first->assistantContent],
            ['role' => 'user', 'content' => [[
                'type' => 'tool_result', 'toolUseID' => 'toolu_01', 'content' => '{"items":[]}', 'isError' => false,
            ]]],
        ], []);

        $body = json_decode((string) $this->sent[1]['request']->getBody(), true);
        $this->assertSame('tool_use', $body['messages'][1]['content'][0]['type']);
        $this->assertSame('toolu_01', $body['messages'][1]['content'][0]['id']);
        $this->assertSame('toolu_01', $body['messages'][2]['content'][0]['tool_use_id']);
        $this->assertFalse($body['messages'][2]['content'][0]['is_error']);
    }

    public function test_omits_fallbacks_when_disabled(): void
    {
        $model = $this->model([$this->apiResponse([['type' => 'text', 'text' => 'ok']])], refusalFallback: false);

        $model->complete('s', [['role' => 'user', 'content' => 'oi']], []);

        $body = json_decode((string) $this->sent[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('fallbacks', $body);
    }

    public function test_invalid_key_is_not_retryable(): void
    {
        $model = $this->model([$this->apiError(401, 'authentication_error', 'invalid x-api-key')]);

        $this->expectException(LanguageModelUnavailable::class);

        $model->complete('s', [['role' => 'user', 'content' => 'oi']], []);
    }

    public function test_overload_bubbles_up_for_the_queue_to_retry(): void
    {
        $model = $this->model([$this->apiError(529, 'overloaded_error', 'Overloaded')]);

        $this->expectException(APIStatusException::class);

        $model->complete('s', [['role' => 'user', 'content' => 'oi']], []);
    }

    private function model(array $responses, bool $refusalFallback = true): ClaudeLanguageModel
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));

        $client = new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0],
        );

        return new ClaudeLanguageModel($client, 'claude-opus-5-5', 'low', 8000, $refusalFallback);
    }

    private function apiResponse(array $content, string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => [
                'input_tokens' => 120,
                'output_tokens' => 8,
                'cache_read_input_tokens' => 100,
                'cache_creation_input_tokens' => 0,
            ],
        ]));
    }

    private function apiError(int $status, string $type, string $message): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode([
            'type' => 'error',
            'error' => ['type' => $type, 'message' => $message],
        ]));
    }
}
