<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects webhook calls not signed by Meta.
 *
 * Meta signs the raw body with the app secret (HMAC-SHA256) and sends it as
 * "X-Hub-Signature-256: sha256=<hex>". The comparison must use the raw body,
 * before any JSON decoding, and a constant-time compare.
 */
class VerifyWhatsAppSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('whatsapp.app_secret');
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! str_starts_with($header, 'sha256=')) {
            return $this->reject($request, 'missing signature or app secret');
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $received = substr($header, strlen('sha256='));

        if (! hash_equals($expected, $received)) {
            return $this->reject($request, 'invalid signature');
        }

        return $next($request);
    }

    private function reject(Request $request, string $reason): Response
    {
        Log::warning('whatsapp.webhook.rejected', [
            'reason' => $reason,
            'ip' => $request->ip(),
        ]);

        return response()->json(['message' => 'Invalid signature.'], Response::HTTP_UNAUTHORIZED);
    }
}
