<?php

namespace App\Agent;

use App\Agent\Exceptions\LanguageModelUnavailable;
use App\Agent\Tools\HandOffToHuman;
use App\Agent\Tools\Tool;
use App\Conversations\Responder;
use App\Enums\MessageDirection;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The AI agent: Claude decides what to say and which tools to call; this
 * class runs the tools, enforces the limits and owns the fallbacks.
 */
class AgentResponder implements Responder
{
    public const FALLBACK_HANDOFF = 'Desculpe, não consegui resolver por aqui. Vou chamar um atendente para continuar a conversa, tudo bem?';

    public const FALLBACK_LIMIT = 'Vou chamar um atendente para continuar o seu atendimento por aqui. 🙂';

    /** @var array<string, Tool> */
    private array $tools;

    /**
     * @param  iterable<Tool>  $tools
     */
    public function __construct(
        private readonly LanguageModel $model,
        private readonly SystemPrompt $prompt,
        private readonly ConversationHistory $history,
        private readonly HandOffToHuman $handOff,
        iterable $tools,
    ) {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function reply(Conversation $conversation, Message $inbound): ?string
    {
        if ($this->reachedDailyLimit($conversation)) {
            return $this->handOff($conversation, 'limite diário de respostas automáticas', self::FALLBACK_LIMIT);
        }

        $messages = $this->history->for($conversation, $inbound);
        $definitions = array_values(array_map(fn (Tool $tool) => $tool->definition(), $this->tools));
        $system = $this->prompt->build();

        try {
            for ($i = 0; $i < config('agent.max_tool_iterations'); $i++) {
                $turn = $this->model->complete($system, $messages, $definitions);
                $this->logUsage($conversation, $turn);

                if ($turn->wasRefused()) {
                    return $this->handOff($conversation, 'o modelo recusou a mensagem', self::FALLBACK_HANDOFF);
                }

                if (! $turn->wantsTools()) {
                    return $turn->text !== '' ? $turn->text : null;
                }

                $messages[] = ['role' => 'assistant', 'content' => $turn->assistantContent];
                $messages[] = ['role' => 'user', 'content' => $this->runTools($turn, $conversation)];
            }
        } catch (LanguageModelUnavailable $e) {
            Log::error('agent.model_unavailable', ['conversation_id' => $conversation->id, 'error' => $e->getMessage()]);

            return $this->handOff($conversation, 'assistente indisponível', self::FALLBACK_HANDOFF);
        }

        return $this->handOff($conversation, 'limite de passos do assistente', self::FALLBACK_HANDOFF);
    }

    /**
     * All results go back in one user message, one tool_result per call.
     * A failing tool returns an error result instead of breaking the reply.
     */
    private function runTools(ModelTurn $turn, Conversation $conversation): array
    {
        $results = [];

        foreach ($turn->toolCalls as $call) {
            $tool = $this->tools[$call->name] ?? null;

            try {
                $output = $tool
                    ? $tool->run($call->input, $conversation)
                    : ['error' => "Ferramenta desconhecida: {$call->name}"];
                $isError = $tool === null;
            } catch (Throwable $e) {
                report($e);
                $output = ['error' => 'A ferramenta falhou. Ofereça um atendente.'];
                $isError = true;
            }

            $results[] = [
                'type' => 'tool_result',
                'toolUseID' => $call->id,
                'content' => json_encode($output, JSON_UNESCAPED_UNICODE),
                'isError' => $isError,
            ];
        }

        return $results;
    }

    private function reachedDailyLimit(Conversation $conversation): bool
    {
        return $conversation->messages()
            ->where('direction', MessageDirection::Outbound)
            ->where('created_at', '>=', now()->subDay())
            ->count() >= config('agent.max_replies_per_conversation_per_day');
    }

    private function handOff(Conversation $conversation, string $reason, string $message): string
    {
        $this->handOff->run(['reason' => $reason], $conversation);

        return $message;
    }

    private function logUsage(Conversation $conversation, ModelTurn $turn): void
    {
        Log::info('agent.turn', [
            'conversation_id' => $conversation->id,
            'stop_reason' => $turn->stopReason,
            'tools' => array_map(fn (ToolCall $call) => $call->name, $turn->toolCalls),
            'usage' => $turn->usage,
        ]);
    }
}
