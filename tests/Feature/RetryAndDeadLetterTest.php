<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use App\Webhooks\Handlers\WebhookHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class RetryAndDeadLetterTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $type = 'invoice.paid', string $eventId = 'evt_x'): WebhookEvent
    {
        return WebhookEvent::create([
            'source' => 'acme', 'event_id' => $eventId, 'type' => $type,
            'payload' => ['invoice_id' => 'inv_1', 'amount_cents' => 100],
        ]);
    }

    public function test_lab_transient_handler_succeeds_on_the_third_attempt(): void
    {
        $event = $this->event('lab.transient', 'evt_lab');

        try {
            (new ProcessWebhookEvent($event->id))->handle();
            $this->fail('Attempt 1 should throw.');
        } catch (RuntimeException $e) {
            $this->assertSame('lab-induced transient failure', $e->getMessage());
        }
        $this->assertSame(1, $event->fresh()?->attempts);

        try {
            (new ProcessWebhookEvent($event->id))->handle();
            $this->fail('Attempt 2 should throw.');
        } catch (RuntimeException $e) {
            $this->assertSame('lab-induced transient failure', $e->getMessage());
        }

        (new ProcessWebhookEvent($event->id))->handle();

        $event->refresh();
        $this->assertSame(WebhookEvent::PROCESSED, $event->status);
        $this->assertSame(3, $event->attempts);
    }

    public function test_job_is_configured_with_a_bounded_retry_policy(): void
    {
        $job = new ProcessWebhookEvent(1);

        $this->assertSame(5, $job->tries());
        $this->assertSame([10, 60, 300, 900], $job->backoff());
    }

    public function test_transient_errors_propagate_so_the_queue_retries_and_event_is_not_dead_yet(): void
    {
        $this->app->bind(FlakyHandler::class, FlakyHandler::class);
        config(['webhooks.handlers' => ['flaky.event' => FlakyHandler::class]]);
        $event = $this->event('flaky.event');

        try {
            (new ProcessWebhookEvent($event->id))->handle();
            $this->fail('Expected the transient error to propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('upstream timeout', $e->getMessage());
        }

        $event->refresh();
        $this->assertSame(WebhookEvent::PROCESSING, $event->status);
        $this->assertSame(1, $event->attempts);
    }

    public function test_exhausted_retries_dead_letter_the_event(): void
    {
        $event = $this->event();

        (new ProcessWebhookEvent($event->id))->failed(new RuntimeException('upstream timeout'));

        $event->refresh();
        $this->assertSame(WebhookEvent::DEAD, $event->status);
        $this->assertSame('upstream timeout', $event->last_error);
        $this->assertNotNull($event->dead_at);
    }

    public function test_unknown_event_type_is_dead_lettered_immediately_without_retry(): void
    {
        $event = $this->event('something.unknown');

        // The sync queue runs the job inline and reports failure instead of retrying it.
        ProcessWebhookEvent::dispatchSync($event->id);

        $event->refresh();
        $this->assertSame(WebhookEvent::DEAD, $event->status);
        $this->assertStringContainsString("No handler for event type 'something.unknown'", (string) $event->last_error);
        $this->assertSame(1, $event->attempts);
    }

    public function test_a_processed_event_is_never_dead_lettered_or_reapplied(): void
    {
        $event = $this->event();
        $event->update(['status' => WebhookEvent::PROCESSED]);

        (new ProcessWebhookEvent($event->id))->failed(new RuntimeException('late failure'));
        (new ProcessWebhookEvent($event->id))->handle();

        $event->refresh();
        $this->assertSame(WebhookEvent::PROCESSED, $event->status);
        $this->assertSame(0, $event->attempts);
    }

    public function test_malformed_invoice_payload_is_unrecoverable(): void
    {
        $event = WebhookEvent::create([
            'source' => 'acme', 'event_id' => 'evt_bad', 'type' => 'invoice.paid', 'payload' => ['invoice_id' => 'inv_1'],
        ]);

        ProcessWebhookEvent::dispatchSync($event->id);

        $this->assertSame(WebhookEvent::DEAD, $event->fresh()?->status);
    }

    public function test_replay_command_requeues_dead_events_and_they_can_succeed(): void
    {
        $event = $this->event();
        $event->update(['status' => WebhookEvent::DEAD, 'attempts' => 5, 'last_error' => 'boom', 'dead_at' => now()]);

        $this->assertSame(0, Artisan::call('webhooks:replay'));
        $this->assertStringContainsString('Replayed 1 event(s).', Artisan::output());

        $event->refresh();
        $this->assertSame(WebhookEvent::PROCESSED, $event->status); // sync queue ran it
        $this->assertNull($event->dead_at);
        $this->assertDatabaseHas('invoices', ['external_id' => 'inv_1']);
    }

    public function test_replay_one_by_id_only_touches_that_event(): void
    {
        Queue::fake();
        $a = $this->event(eventId: 'a');
        $b = $this->event(eventId: 'b');
        $a->update(['status' => WebhookEvent::DEAD]);
        $b->update(['status' => WebhookEvent::DEAD]);

        $this->assertSame(0, Artisan::call('webhooks:replay', ['id' => $a->id]));

        $this->assertSame(WebhookEvent::RECEIVED, $a->fresh()?->status);
        $this->assertSame(WebhookEvent::DEAD, $b->fresh()?->status);
        Queue::assertPushed(ProcessWebhookEvent::class, 1);
    }

    public function test_dead_command_lists_dead_events(): void
    {
        $this->event()->update(['status' => WebhookEvent::DEAD, 'last_error' => 'boom']);

        $this->assertSame(0, Artisan::call('webhooks:dead'));
        $this->assertStringContainsString('evt_x', Artisan::output());
    }
}

class FlakyHandler implements WebhookHandler
{
    public function handle(WebhookEvent $event): void
    {
        throw new RuntimeException('upstream timeout');
    }
}
