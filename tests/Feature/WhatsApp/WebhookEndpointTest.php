<?php

namespace Tests\Feature\WhatsApp;

use App\Jobs\ProcessWhatsAppWebhook;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsWhatsAppPayloads;
use Tests\TestCase;

class WebhookEndpointTest extends TestCase
{
    use BuildsWhatsAppPayloads;

    public function test_verification_returns_the_challenge_when_token_matches(): void
    {
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=1158201444')
            ->assertOk()
            ->assertSeeText('1158201444', escape: false)
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function test_verification_is_forbidden_with_wrong_token(): void
    {
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=123')
            ->assertForbidden();
    }

    public function test_verification_is_forbidden_when_no_token_is_configured(): void
    {
        config(['whatsapp.verify_token' => null]);

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=123')
            ->assertForbidden();
    }

    public function test_post_without_signature_is_rejected(): void
    {
        Queue::fake();

        $this->postJson('/api/webhooks/whatsapp', $this->textMessagePayload())
            ->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_post_with_signature_from_another_secret_is_rejected(): void
    {
        Queue::fake();
        $raw = json_encode($this->textMessagePayload());

        $this->call('POST', '/api/webhooks/whatsapp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $this->signature($raw, 'attacker-secret'),
        ], content: $raw)->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_signed_post_is_acknowledged_and_queued(): void
    {
        Queue::fake();
        $payload = $this->textMessagePayload();

        $this->postSignedWebhook($payload)->assertOk();

        Queue::assertPushed(ProcessWhatsAppWebhook::class, fn ($job) => $job->payload === $payload);
    }
}
