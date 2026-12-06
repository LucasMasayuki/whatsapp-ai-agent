<?php

namespace App\Agent\Tools;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use Illuminate\Support\Facades\Log;

/**
 * Pauses the bot for this conversation. From now on only a person answers,
 * until someone hands the conversation back in the admin panel.
 */
class HandOffToHuman implements Tool
{
    public function name(): string
    {
        return 'hand_off_to_human';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Transfere a conversa para um atendente humano. Use quando o cliente pedir uma pessoa, reclamar, pedir reembolso ou cancelamento, relatar problema com pedido entregue, falar de alergia grave, ou quando você não souber resolver.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'reason' => ['type' => 'string', 'description' => 'Resumo curto do motivo, para o atendente.'],
                ],
                'required' => ['reason'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    public function run(array $input, Conversation $conversation): array
    {
        $reason = mb_substr((string) ($input['reason'] ?? 'sem motivo informado'), 0, 255);

        $conversation->update([
            'status' => ConversationStatus::Human,
            'handoff_reason' => $reason,
        ]);

        Log::info('agent.handoff', ['conversation_id' => $conversation->id, 'reason' => $reason]);

        return [
            'transferred' => true,
            'note' => 'Avise o cliente que um atendente vai continuar a conversa em breve. Não prometa prazo.',
        ];
    }
}
