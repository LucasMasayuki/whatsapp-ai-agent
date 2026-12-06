<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    /**
     * Handshake Meta runs when you register the webhook URL.
     * PHP turns "hub.mode" into "hub_mode" in the query string.
     */
    public function verify(Request $request): Response
    {
        $token = (string) config('whatsapp.verify_token');

        $valid = $request->query('hub_mode') === 'subscribe'
            && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token'));

        if (! $valid) {
            return response('Forbidden', Response::HTTP_FORBIDDEN);
        }

        return response((string) $request->query('hub_challenge'), Response::HTTP_OK)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * Acknowledge fast and process in the queue: Meta retries webhooks that
     * don't get a 200 quickly, so no business logic runs in the request.
     */
    public function receive(Request $request): Response
    {
        ProcessWhatsAppWebhook::dispatch($request->json()->all());

        return response('', Response::HTTP_OK);
    }
}
