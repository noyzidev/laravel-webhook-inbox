<?php

namespace App\Webhooks\Handlers;

use App\Models\WebhookEvent;
use RuntimeException;

/**
 * Lab-only handler. Throws a transient error until the event has been attempted
 * three times, then succeeds with no side effects. This lets the queue retry
 * path be exercised without a real downstream dependency.
 */
class LabTransientHandler implements WebhookHandler
{
    public function handle(WebhookEvent $event): void
    {
        if ($event->attempts < 3) {
            throw new RuntimeException('lab-induced transient failure');
        }
    }
}
