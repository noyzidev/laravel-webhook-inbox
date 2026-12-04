<?php

namespace Tests;

use App\Webhooks\Signature;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    /**
     * POST a signed webhook. Pass overrides to break one thing at a time.
     *
     * @param  array<string, mixed>  $payload
     * @return TestResponse<Response>
     */
    protected function postWebhook(array $payload, string $source = 'acme', ?string $secret = null, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $signature ??= Signature::compute($secret ?? 'test-secret-new', $timestamp, $body);

        return $this->call('POST', "/api/webhooks/$source", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }

    /** @return array<string, mixed> */
    protected function invoicePaid(string $eventId = 'evt_1', string $invoiceId = 'inv_100', int $amount = 4200): array
    {
        return [
            'id' => $eventId,
            'type' => 'invoice.paid',
            'data' => ['invoice_id' => $invoiceId, 'amount_cents' => $amount, 'currency' => 'usd'],
        ];
    }
}
