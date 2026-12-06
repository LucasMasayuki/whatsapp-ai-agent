<?php

namespace App\Providers;

use Anthropic\Client;
use App\Agent\AgentResponder;
use App\Agent\ClaudeLanguageModel;
use App\Agent\LanguageModel;
use App\Agent\Tools\CheckDeliveryFee;
use App\Agent\Tools\CheckOpeningHours;
use App\Agent\Tools\GetMenu;
use App\Agent\Tools\HandOffToHuman;
use App\Agent\Tools\LookUpOrder;
use App\Conversations\EchoResponder;
use App\Conversations\Responder;
use App\WhatsApp\WhatsAppClient;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WhatsAppClient::class, fn () => WhatsAppClient::fromConfig());

        $this->app->singleton(LanguageModel::class, fn () => new ClaudeLanguageModel(
            // No key: the SDK falls back to its credential chain (e.g. `ant auth login`).
            client: new Client(apiKey: config('agent.anthropic.api_key') ?: null),
            model: config('agent.anthropic.model'),
            effort: config('agent.anthropic.effort'),
            maxTokens: config('agent.anthropic.max_tokens'),
            refusalFallback: config('agent.anthropic.refusal_fallback'),
        ));

        $this->app->when(AgentResponder::class)
            ->needs('$tools')
            ->give(fn (Application $app) => [
                $app->make(GetMenu::class),
                $app->make(CheckDeliveryFee::class),
                $app->make(LookUpOrder::class),
                $app->make(CheckOpeningHours::class),
                $app->make(HandOffToHuman::class),
            ]);

        $this->app->bind(Responder::class, fn (Application $app) => match (config('agent.driver')) {
            'claude' => $app->make(AgentResponder::class),
            default => $app->make(EchoResponder::class),
        });
    }

    public function boot(): void
    {
        //
    }
}
