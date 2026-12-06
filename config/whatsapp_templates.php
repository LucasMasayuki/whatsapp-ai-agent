<?php

/*
| Templates the business sends first (outside the 24h window).
|
| Each one must be created and approved in WhatsApp Manager with the same
| name, language, body and buttons — see docs/whatsapp-templates.md.
| "body" mirrors the approved text: it is what the panel and the agent's
| history show. {{1}}, {{2}}... are filled from "params", in order.
| A "{order}" in a button payload becomes the order code.
*/

return [

    'templates' => [

        'order_confirmed' => [
            'name' => 'pedido_confirmado',
            'language' => 'pt_BR',
            'category' => 'utility',
            'params' => ['customer_name', 'order_code', 'eta'],
            'body' => 'Oi, {{1}}! Recebemos seu pedido *{{2}}*. A previsão de entrega é às {{3}}. Avisamos por aqui quando ele sair para entrega.',
            'buttons' => [
                ['label' => 'Parar notificações', 'payload' => 'OPT_OUT'],
            ],
        ],

        'order_out_for_delivery' => [
            'name' => 'pedido_saiu_para_entrega',
            'language' => 'pt_BR',
            'category' => 'utility',
            'params' => ['customer_name', 'order_code', 'eta'],
            'body' => '{{1}}, seu pedido *{{2}}* saiu para entrega e deve chegar por volta das {{3}}. 🛵',
            'buttons' => [
                ['label' => 'Parar notificações', 'payload' => 'OPT_OUT'],
            ],
        ],

        'order_feedback' => [
            'name' => 'avaliacao_pedido',
            'language' => 'pt_BR',
            'category' => 'marketing',
            'params' => ['customer_name', 'order_code'],
            'body' => 'Oi, {{1}}! Seu pedido *{{2}}* chegou bem? Conta pra gente como foi:',
            'buttons' => [
                ['label' => '😀 Ótimo', 'payload' => 'FEEDBACK:{order}:good'],
                ['label' => '😐 Ok', 'payload' => 'FEEDBACK:{order}:ok'],
                ['label' => '😞 Ruim', 'payload' => 'FEEDBACK:{order}:bad'],
            ],
        ],

    ],

    /*
    | Order status => template event.
    */
    'order_events' => [
        'received' => 'order_confirmed',
        'out_for_delivery' => 'order_out_for_delivery',
        'delivered' => 'order_feedback',
    ],

    // Ask for feedback a while after delivery, not the second it lands.
    'feedback_delay_minutes' => (int) env('WHATSAPP_FEEDBACK_DELAY_MINUTES', 30),

    // Texts that stop / restart notifications (compared without accents, case-insensitive).
    'opt_out_keywords' => ['sair', 'parar', 'stop', 'cancelar notificacoes'],
    'opt_in_keywords' => ['voltar', 'receber notificacoes'],

];
