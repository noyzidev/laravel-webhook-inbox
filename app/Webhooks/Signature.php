<?php

namespace App\Webhooks;

/**
 * Signing scheme: HMAC-SHA256 over "{timestamp}.{raw body}", sent as "v1=<hex>".
 *
 * Binding the timestamp into the signature stops an attacker from replaying a captured
 * request later with a fresh timestamp header.
 */
final class Signature
{
    public static function compute(string $secret, int $timestamp, string $body): string
    {
        return 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * @param  list<string>  $secrets  any of these may have signed the request (rotation)
     */
    public static function isValid(array $secrets, int $timestamp, string $body, string $header): bool
    {
        foreach ($secrets as $secret) {
            // hash_equals keeps the comparison constant-time.
            if (hash_equals(self::compute($secret, $timestamp, $body), $header)) {
                return true;
            }
        }

        return false;
    }
}
