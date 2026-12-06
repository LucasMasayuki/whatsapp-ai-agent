<?php

return [

    /*
    | "claude" uses the Anthropic API. "echo" keeps the placeholder responder,
    | useful to test the WhatsApp pipeline without an API key.
    | Default: claude when a key is set, echo otherwise.
    */
    'driver' => env('AGENT_DRIVER', env('ANTHROPIC_API_KEY') ? 'claude' : 'echo'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        // Chat replies don't need deep reasoning: low effort = faster and cheaper.
        'effort' => env('ANTHROPIC_EFFORT', 'low'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 8000),
        // Server-side retry on another model if a request is refused.
        // Turn off for models without server-side fallbacks (e.g. Haiku).
        'refusal_fallback' => (bool) env('ANTHROPIC_REFUSAL_FALLBACK', true),
    ],

    /*
    | Cost and safety limits.
    */
    'max_tool_iterations' => (int) env('AGENT_MAX_TOOL_ITERATIONS', 5),
    'history_messages' => (int) env('AGENT_HISTORY_MESSAGES', 20),
    'max_replies_per_conversation_per_day' => (int) env('AGENT_MAX_REPLIES_PER_DAY', 40),

    /*
    | Wait this long before answering, so a customer who sends three short
    | messages in a row gets one answer to all of them.
    */
    'debounce_seconds' => (int) env('AGENT_DEBOUNCE_SECONDS', 4),

    /*
    | Fictional business used by the demo.
    */
    'business' => [
        'name' => 'Pizzaria Forno Demo',
        'timezone' => 'America/Sao_Paulo',
        // ISO weekday (1 = Monday) => [open, close]. Closing after midnight is not supported.
        'opening_hours' => [
            1 => null,
            2 => ['18:00', '23:00'],
            3 => ['18:00', '23:00'],
            4 => ['18:00', '23:00'],
            5 => ['18:00', '23:59'],
            6 => ['18:00', '23:59'],
            7 => ['18:00', '23:00'],
        ],
        'order_url' => 'https://example.com/pedir',
        'faq' => [
            'Endereço' => 'Rua Exemplo, 123 — Vila Demo, São Paulo (retirada no balcão disponível).',
            'Pagamento' => 'PIX, cartão de crédito e débito na entrega, ou pelo site. Não aceitamos cheque.',
            'Como pedir' => 'Os pedidos são feitos pelo site. O WhatsApp tira dúvidas e acompanha pedidos.',
            'Massa' => 'Massa de fermentação natural de 48h. Opção sem glúten na pizza média, preparada na mesma cozinha (pode haver contaminação cruzada).',
            'Borda recheada' => 'Catupiry ou cheddar, R$ 12 a mais em qualquer pizza grande.',
            'Cancelamento' => 'Pedidos podem ser cancelados até a saída para entrega. Reembolsos são tratados por um atendente.',
        ],
    ],

];
