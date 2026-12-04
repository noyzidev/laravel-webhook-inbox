<?php

namespace App\Jobs;

use App\Exceptions\UnrecoverableWebhookException;
use App\Models\WebhookEvent;
use App\Webhooks\Handlers\WebhookHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $webhookEventId) {}

    public function tries(): int
    {
        return (int) config('webhooks.max_attempts');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        /** @var list<int> */
        return config('webhooks.backoff_seconds');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        // Never run two workers on the same event at once.
        return [(new WithoutOverlapping((string) $this->webhookEventId))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        // Already done (a re-delivered queue message, or a replay of a processed event): nothing to do.
        if ($event === null || $event->status === WebhookEvent::PROCESSED) {
            return;
        }

        $event->update(['status' => WebhookEvent::PROCESSING, 'attempts' => $event->attempts + 1]);

        // Look the type up in the array itself: event types contain dots, which config() would treat as nesting.
        $handlers = (array) config('webhooks.handlers');
        $handlerClass = $handlers[$event->type] ?? null;
        if (! is_string($handlerClass) || ! is_a($handlerClass, WebhookHandler::class, true)) {
            $this->failPermanently($event, new UnrecoverableWebhookException("No handler for event type '{$event->type}'"));

            return;
        }

        try {
            app($handlerClass)->handle($event);
        } catch (UnrecoverableWebhookException $e) {
            $this->failPermanently($event, $e);

            return;
        }

        $event->update([
            'status' => WebhookEvent::PROCESSED,
            'processed_at' => now(),
            'last_error' => null,
        ]);
    }

    /** Called by the queue once all attempts are used up (or after fail()). This is the dead-letter step. */
    public function failed(Throwable $e): void
    {
        $event = WebhookEvent::find($this->webhookEventId);
        if ($event !== null && $event->status !== WebhookEvent::PROCESSED) {
            $this->markDead($event, $e);
        }
    }

    private function failPermanently(WebhookEvent $event, Throwable $e): void
    {
        $this->markDead($event, $e);

        // Tell the queue not to retry: this error cannot be fixed by trying again.
        $this->fail($e);
    }

    private function markDead(WebhookEvent $event, Throwable $e): void
    {
        $event->update([
            'status' => WebhookEvent::DEAD,
            'last_error' => mb_substr($e->getMessage(), 0, 1000),
            'dead_at' => now(),
        ]);
    }
}
