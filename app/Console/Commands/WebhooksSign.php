<?php

namespace App\Console\Commands;

use App\Webhooks\Signature;
use Illuminate\Console\Command;

class WebhooksSign extends Command
{
    protected $signature = 'webhooks:sign {source} {body : JSON request body} {--secret= : Signing secret (defaults to the first configured secret)}';

    protected $description = 'Print the timestamp and signature headers for a request body (to try the endpoint with curl)';

    public function handle(): int
    {
        $source = (string) $this->argument('source');
        $secret = $this->option('secret') ?? config("webhooks.sources.$source.secrets.0");

        if (! is_string($secret) || $secret === '') {
            $this->error("No secret configured for source '$source'. Set WEBHOOK_ACME_SECRETS or pass --secret.");

            return self::FAILURE;
        }

        $timestamp = time();
        $this->line('X-Webhook-Timestamp: '.$timestamp);
        $this->line('X-Webhook-Signature: '.Signature::compute($secret, $timestamp, (string) $this->argument('body')));

        return self::SUCCESS;
    }
}
