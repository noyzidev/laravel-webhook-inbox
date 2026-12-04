<?php

use App\Webhooks\Handlers\InvoicePaidHandler;
use App\Webhooks\Handlers\LabTransientHandler;

/**
 * Webhook sources this inbox accepts.
 *
 * Each source has one or more signing secrets (comma separated in the env var, so
 * a secret can be rotated without downtime: add the new one, deploy, then remove the old one).
 */
return [
    // Reject requests whose timestamp differs from server time by more than this many seconds.
    'tolerance_seconds' => (int) env('WEBHOOK_TOLERANCE_SECONDS', 300),

    // Requests per minute allowed per source (counted in the default cache store; use Redis in production).
    'rate_limit_per_minute' => (int) env('WEBHOOK_RATE_LIMIT_PER_MINUTE', 120),

    // Queue retry policy: number of attempts and backoff in seconds between them.
    'max_attempts' => (int) env('WEBHOOK_MAX_ATTEMPTS', 5),
    'backoff_seconds' => array_values(array_map(
        static fn (string $s): int => (int) $s,
        array_filter(
            array_map('trim', explode(',', (string) env('WEBHOOK_BACKOFF_SECONDS', '10,60,300,900'))),
            static fn (string $s): bool => $s !== ''
        )
    )),

    'sources' => [
        // A fictional payment provider used by the demo and the tests.
        'acme' => [
            'secrets' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('WEBHOOK_ACME_SECRETS', ''))
            ))),
        ],
    ],

    // event type => handler class (must implement App\Webhooks\Handlers\WebhookHandler)
    'handlers' => [
        'invoice.paid' => InvoicePaidHandler::class,
        // Lab-only: fails on the first two attempts, succeeds on the third. Used to demonstrate retries.
        'lab.transient' => LabTransientHandler::class,
    ],
];
