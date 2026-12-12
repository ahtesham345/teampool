<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class VerifyWebhookSignature
{
    private const MAX_BODY_BYTES = 65536;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.payments.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            Log::error('WEBHOOK_SECRET is not configured.');

            return response()->json(['message' => 'Webhook not configured.'], 500);
        }

        $body = $request->getContent();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        $signature = $request->header('X-Signature');
        $expected = hash_hmac('sha256', $body, $secret);

        if (! is_string($signature) || ! hash_equals($expected, $signature)) {
            Log::warning('Payment webhook rejected: invalid signature.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        return $next($request);
    }
}
