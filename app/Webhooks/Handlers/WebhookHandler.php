<?php

namespace App\Webhooks\Handlers;

use App\Exceptions\UnrecoverableWebhookException;
use App\Models\WebhookEvent;

interface WebhookHandler
{
    /**
     * Apply the event. Throw {@see UnrecoverableWebhookException} for events that
     * can never succeed (retrying would only waste attempts); any other exception is retried.
     */
    public function handle(WebhookEvent $event): void;
}
