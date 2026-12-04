<?php

namespace App\Console\Commands;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Console\Command;

class WebhooksReplay extends Command
{
    protected $signature = 'webhooks:replay {id? : Replay one dead event by id; omit to replay all dead events}';

    protected $description = 'Re-queue dead-lettered webhook events after the cause is fixed';

    public function handle(): int
    {
        $query = WebhookEvent::where('status', WebhookEvent::DEAD);
        if ($this->argument('id') !== null) {
            $query->whereKey($this->argument('id'));
        }

        $count = 0;
        foreach ($query->get() as $event) {
            $event->update([
                'status' => WebhookEvent::RECEIVED,
                'attempts' => 0,
                'last_error' => null,
                'dead_at' => null,
            ]);
            ProcessWebhookEvent::dispatch($event->id);
            $count++;
        }

        $this->info("Replayed {$count} event(s).");

        return self::SUCCESS;
    }
}
