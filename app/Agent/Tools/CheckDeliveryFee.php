<?php

namespace App\Agent\Tools;

use App\Models\Conversation;
use App\Models\DeliveryZone;

class CheckDeliveryFee implements Tool
{
    public function name(): string
    {
        return 'check_delivery_fee';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Informa se entregamos em um bairro, a taxa de entrega e o tempo estimado. Use quando o cliente perguntar sobre entrega, taxa ou prazo.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'neighborhood' => ['type' => 'string', 'description' => 'Nome do bairro informado pelo cliente.'],
                ],
                'required' => ['neighborhood'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    public function run(array $input, Conversation $conversation): array
    {
        $zone = DeliveryZone::findByName((string) ($input['neighborhood'] ?? ''));

        if (! $zone) {
            return [
                'delivers' => false,
                'served_neighborhoods' => DeliveryZone::orderBy('neighborhood')->pluck('neighborhood')->all(),
                'note' => 'Retirada no balcão é sempre possível.',
            ];
        }

        return [
            'delivers' => true,
            'neighborhood' => $zone->neighborhood,
            'fee' => Money::format($zone->fee_cents),
            'eta_minutes' => $zone->eta_minutes,
        ];
    }
}
