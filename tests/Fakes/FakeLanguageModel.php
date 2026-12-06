<?php

namespace Tests\Fakes;

use App\Agent\LanguageModel;
use App\Agent\ModelTurn;
use App\Agent\ToolCall;
use Closure;
use RuntimeException;

/**
 * Scripted model: returns the queued turns in order and records every call.
 */
class FakeLanguageModel implements LanguageModel
{
    /** @var list<ModelTurn|Closure> */
    private array $script = [];

    /** @var list<array{system: string, messages: array, tools: array}> */
    public array $calls = [];

    public function __construct(ModelTurn|Closure ...$turns)
    {
        $this->script = $turns;
    }

    public static function text(string $text): ModelTurn
    {
        return new ModelTurn('end_turn', $text, [], [['type' => 'text', 'text' => $text]]);
    }

    /**
     * @param  array<string, array>  $calls  tool name => input
     */
    public static function tools(array $calls): ModelTurn
    {
        $toolCalls = [];
        $content = [];
        $n = 0;

        foreach ($calls as $name => $input) {
            $id = 'toolu_'.(++$n).'_'.$name;
            $toolCalls[] = new ToolCall($id, $name, $input);
            $content[] = ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input];
        }

        return new ModelTurn('tool_use', '', $toolCalls, $content);
    }

    public static function refusal(): ModelTurn
    {
        return new ModelTurn('refusal', '', [], []);
    }

    public function complete(string $system, array $messages, array $tools): ModelTurn
    {
        $this->calls[] = compact('system', 'messages', 'tools');

        $next = array_shift($this->script)
            ?? throw new RuntimeException('FakeLanguageModel: no more scripted turns.');

        return $next instanceof Closure ? $next() : $next;
    }

    /**
     * Tool results the agent sent back on call number $call (0-based).
     */
    public function toolResultsSentOn(int $call): array
    {
        $last = end($this->calls[$call]['messages']);

        return collect($last['content'])
            ->map(fn (array $result) => [
                'toolUseID' => $result['toolUseID'],
                'isError' => $result['isError'],
                'data' => json_decode($result['content'], true),
            ])->all();
    }
}
