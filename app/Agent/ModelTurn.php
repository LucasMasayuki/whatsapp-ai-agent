<?php

namespace App\Agent;

/**
 * One model response, reduced to what the agent loop needs.
 *
 * $assistantContent is the provider's raw content (text, tool calls and
 * thinking blocks): it goes back into the next request unchanged.
 */
final readonly class ModelTurn
{
    /**
     * @param  list<ToolCall>  $toolCalls
     * @param  array{input?: int, output?: int, cache_read?: int, cache_write?: int}  $usage
     */
    public function __construct(
        public ?string $stopReason,
        public string $text,
        public array $toolCalls,
        public array $assistantContent,
        public array $usage = [],
    ) {}

    public function wantsTools(): bool
    {
        return $this->stopReason === 'tool_use' && $this->toolCalls !== [];
    }

    public function wasRefused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
