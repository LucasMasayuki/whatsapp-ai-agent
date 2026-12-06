<?php

namespace App\Agent;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Agent\Exceptions\LanguageModelUnavailable;

/**
 * Claude via the official Anthropic PHP SDK (Messages API).
 */
class ClaudeLanguageModel implements LanguageModel
{
    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        private readonly string $effort,
        private readonly int $maxTokens,
        private readonly bool $refusalFallback,
    ) {}

    public function complete(string $system, array $messages, array $tools): ModelTurn
    {
        try {
            $response = $this->client->beta->messages->create(
                maxTokens: $this->maxTokens,
                messages: $messages,
                model: $this->model,
                // Stable prompt + tools are cached: later turns pay ~10% for them.
                system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
                tools: $tools,
                outputConfig: ['effort' => $this->effort],
                fallbacks: $this->refusalFallback ? 'default' : null,
                betas: $this->refusalFallback ? ['server-side-fallback-2026-07-01'] : null,
            );
        } catch (APIStatusException $e) {
            $status = (int) $e->status;

            if ($status === 429 || $status >= 500) {
                throw $e;
            }

            throw new LanguageModelUnavailable("Claude API error {$status}: {$e->getMessage()}", $status, $e);
        }

        $text = '';
        $toolCalls = [];

        foreach ($response->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            } elseif ($block instanceof BetaToolUseBlock) {
                $toolCalls[] = new ToolCall($block->id, $block->name, $block->input);
            }
        }

        return new ModelTurn(
            stopReason: $response->stopReason,
            text: trim($text),
            toolCalls: $toolCalls,
            assistantContent: $response->content,
            usage: [
                'input' => $response->usage->inputTokens,
                'output' => $response->usage->outputTokens,
                'cache_read' => $response->usage->cacheReadInputTokens ?? 0,
                'cache_write' => $response->usage->cacheCreationInputTokens ?? 0,
            ],
        );
    }
}
