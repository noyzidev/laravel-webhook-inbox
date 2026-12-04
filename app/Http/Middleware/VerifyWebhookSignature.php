<?php

namespace App\Http\Middleware;

use App\Webhooks\Signature;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects anything that is not signed by a known source, or that is too old/new.
 * Runs on the raw body, before any JSON parsing is trusted.
 */
class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $source = (string) $request->route('source');
        $secrets = config("webhooks.sources.$source.secrets");

        if (! is_array($secrets) || $secrets === []) {
            return $this->reject('unknown_source', 404);
        }

        $timestamp = $request->header('X-Webhook-Timestamp');
        $signature = $request->header('X-Webhook-Signature');

        if (! is_string($timestamp) || ! ctype_digit($timestamp) || ! is_string($signature)) {
            return $this->reject('missing_signature_headers', 401);
        }

        $tolerance = (int) config('webhooks.tolerance_seconds');
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return $this->reject('timestamp_outside_tolerance', 401);
        }

        /** @var list<string> $secrets */
        if (! Signature::isValid($secrets, (int) $timestamp, $request->getContent(), $signature)) {
            return $this->reject('invalid_signature', 401);
        }

        return $next($request);
    }

    private function reject(string $error, int $status): JsonResponse
    {
        return response()->json(['error' => $error], $status);
    }
}
