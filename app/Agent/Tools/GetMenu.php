<?php

namespace App\Agent\Tools;

use App\Models\Conversation;
use App\Models\MenuItem;

class GetMenu implements Tool
{
    public function name(): string
    {
        return 'get_menu';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Lista os itens disponíveis do cardápio com preço. Use sempre que o cliente perguntar sabores, preços ou o que tem no cardápio. Nunca informe preço ou item sem consultar esta ferramenta.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'category' => [
                        'type' => 'string',
                        'enum' => ['pizza', 'bebida', 'sobremesa'],
                        'description' => 'Filtra por categoria. Omita para ver tudo.',
                    ],
                ],
                'required' => [],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    public function run(array $input, Conversation $conversation): array
    {
        $items = MenuItem::where('available', true)
            ->when($input['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->orderBy('category')
            ->orderBy('price_cents')
            ->get();

        return [
            'items' => $items->map(fn (MenuItem $item) => [
                'category' => $item->category,
                'name' => $item->name,
                'description' => $item->description,
                'price' => Money::format($item->price_cents),
            ])->all(),
        ];
    }
}
