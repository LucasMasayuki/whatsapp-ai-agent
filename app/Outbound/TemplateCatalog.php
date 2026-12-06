<?php

namespace App\Outbound;

use InvalidArgumentException;

/**
 * Builds the Cloud API "template" payload for an event, plus the readable
 * text stored for the panel and the agent's history.
 */
class TemplateCatalog
{
    /**
     * @param  array<string, string>  $values  e.g. ['customer_name' => 'Maria', 'order_code' => 'FD-1', ...]
     * @return array{template: string, language: string, category: string, components: list<array>, preview: string, buttons: list<array{label: string, payload: string}>}
     */
    public function build(string $event, array $values, string $orderCode = ''): array
    {
        $definition = config("whatsapp_templates.templates.{$event}")
            ?? throw new InvalidArgumentException("Unknown template event [{$event}].");

        $params = array_map(
            fn (string $key) => (string) ($values[$key] ?? throw new InvalidArgumentException("Missing template value [{$key}].")),
            $definition['params'],
        );

        $buttons = array_map(fn (array $button) => [
            'label' => $button['label'],
            'payload' => str_replace('{order}', $orderCode, $button['payload']),
        ], $definition['buttons'] ?? []);

        $components = [[
            'type' => 'body',
            'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $params),
        ]];

        // Quick-reply payloads are set per message, so a tap tells us which order it was about.
        foreach ($buttons as $index => $button) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => (string) $index,
                'parameters' => [['type' => 'payload', 'payload' => $button['payload']]],
            ];
        }

        $preview = $definition['body'];
        foreach ($params as $i => $text) {
            $preview = str_replace('{{'.($i + 1).'}}', $text, $preview);
        }

        return [
            'template' => $definition['name'],
            'language' => $definition['language'],
            'category' => $definition['category'],
            'components' => $components,
            'preview' => $preview,
            'buttons' => $buttons,
        ];
    }
}
