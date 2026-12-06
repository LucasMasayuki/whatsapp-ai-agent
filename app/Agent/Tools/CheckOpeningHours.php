<?php

namespace App\Agent\Tools;

use App\Models\Conversation;
use Carbon\CarbonImmutable;

/**
 * Current time lives in a tool, not in the system prompt: a timestamp in the
 * prompt would change on every request and break prompt caching.
 */
class CheckOpeningHours implements Tool
{
    private const WEEKDAYS = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];

    public function name(): string
    {
        return 'check_opening_hours';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Diz se a pizzaria está aberta agora, a data e hora atuais, e o horário de funcionamento da semana.',
            'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'required' => [], 'additionalProperties' => false],
            'strict' => true,
        ];
    }

    public function run(array $input, Conversation $conversation): array
    {
        $hours = config('agent.business.opening_hours');
        $now = CarbonImmutable::now(config('agent.business.timezone'));
        $today = $hours[$now->isoWeekday()] ?? null;

        $openNow = $today !== null
            && $now->format('H:i') >= $today[0]
            && $now->format('H:i') < $today[1];

        return [
            'now' => self::WEEKDAYS[$now->isoWeekday()].' '.$now->format('d/m H:i'),
            'open_now' => $openNow,
            'week' => collect($hours)->mapWithKeys(fn ($range, $day) => [
                self::WEEKDAYS[$day] => $range ? "{$range[0]}–{$range[1]}" : 'fechado',
            ])->all(),
        ];
    }
}
