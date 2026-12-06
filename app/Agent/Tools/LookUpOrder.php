<?php

namespace App\Agent\Tools;

use App\Models\Conversation;
use App\Models\Order;

/**
 * Only returns orders placed from the same WhatsApp number that is asking:
 * knowing someone else's order code is not enough to see their order.
 */
class LookUpOrder implements Tool
{
    public function name(): string
    {
        return 'look_up_order';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Consulta status, itens, total e previsão de entrega de um pedido do cliente que está conversando. Sem código, retorna o pedido mais recente dele.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'order_code' => ['type' => 'string', 'description' => 'Código do pedido, ex.: FD-1042. Opcional.'],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    public function run(array $input, Conversation $conversation): array
    {
        $code = strtoupper(trim((string) ($input['order_code'] ?? '')));

        $order = Order::where('customer_wa_id', $conversation->contact->wa_id)
            ->when($code !== '', fn ($q) => $q->where('code', $code))
            ->latest('placed_at')
            ->first();

        if (! $order) {
            return [
                'found' => false,
                'note' => $code !== ''
                    ? 'Nenhum pedido com esse código para este número de WhatsApp.'
                    : 'Nenhum pedido encontrado para este número de WhatsApp.',
            ];
        }

        $tz = config('agent.business.timezone');

        return [
            'found' => true,
            'code' => $order->code,
            'status' => $order->statusLabel(),
            'items' => $order->items,
            'total' => Money::format($order->total_cents),
            'placed_at' => $order->placed_at->timezone($tz)->format('d/m H:i'),
            'eta' => in_array($order->status, ['delivered', 'canceled'], true)
                ? null
                : $order->eta_at?->timezone($tz)->format('H:i'),
        ];
    }
}
