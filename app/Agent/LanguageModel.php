<?php

namespace App\Agent;

use App\Agent\Exceptions\LanguageModelUnavailable;

interface LanguageModel
{
    /**
     * @param  list<array{role: string, content: mixed}>  $messages
     * @param  list<array>  $tools  Tool definitions (name, description, inputSchema)
     *
     * @throws LanguageModelUnavailable when the error won't go away with a retry (bad key, invalid request)
     */
    public function complete(string $system, array $messages, array $tools): ModelTurn;
}
