<?php

namespace App\Agent\Tools;

use App\Models\Conversation;

/**
 * A function the model may call. The model only asks; this code decides
 * what actually runs and what data comes back.
 */
interface Tool
{
    public function name(): string;

    /**
     * Definition sent to the model: name, description, inputSchema.
     */
    public function definition(): array;

    /**
     * @return array Result returned to the model as JSON.
     */
    public function run(array $input, Conversation $conversation): array;
}
