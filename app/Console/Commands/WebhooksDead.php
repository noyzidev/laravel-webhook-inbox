<?php

namespace App\Console\Commands;

use App\Models\WebhookEvent;
use Illuminate\Console\Command;

class WebhooksDead extends Command
{
    protected $signature = 'webhooks:dead';

    protected $description = 'List dead-lettered webhook events';

    public function handle(): int
    {
        $rows = WebhookEvent::where('status', WebhookEvent::DEAD)->orderBy('id')->get()
            ->map(fn (WebhookEvent $e): array => [
                $e->id, $e->source, $e->event_id, $e->type, $e->attempts, mb_substr((string) $e->last_error, 0, 60),
            ])->all();

        $this->table(['id', 'source', 'event_id', 'type', 'attempts', 'last_error'], $rows);

        return self::SUCCESS;
    }
}
