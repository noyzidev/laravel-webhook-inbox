<?php

namespace App\Webhooks\Handlers;

use App\Exceptions\UnrecoverableWebhookException;
use App\Models\Invoice;
use App\Models\WebhookEvent;

class InvoicePaidHandler implements WebhookHandler
{
    public function handle(WebhookEvent $event): void
    {
        $invoiceId = $event->payload['invoice_id'] ?? null;
        $amount = $event->payload['amount_cents'] ?? null;

        if (! is_string($invoiceId) || $invoiceId === '' || ! is_int($amount) || $amount < 0) {
            throw new UnrecoverableWebhookException('invoice.paid needs a string invoice_id and an integer amount_cents');
        }

        $currency = $event->payload['currency'] ?? 'USD';

        // updateOrCreate on the external id, so applying the same event twice has the same end state.
        Invoice::updateOrCreate(
            ['external_id' => $invoiceId],
            [
                'amount_cents' => $amount,
                'currency' => is_string($currency) ? strtoupper($currency) : 'USD',
                // When we first received the event, not now(): a replay must not move the payment time.
                'paid_at' => $event->received_at,
            ],
        );
    }
}
