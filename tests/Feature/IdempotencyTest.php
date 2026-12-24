<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEvent;
use App\Models\Invoice;
use App\Models\WebhookEvent;
use App\Webhooks\Handlers\InvoicePaidHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_redelivered_event_is_acknowledged_but_not_stored_or_queued_twice(): void
    {
        Queue::fake();

        $this->postWebhook($this->invoicePaid())->assertStatus(202);
        $this->postWebhook($this->invoicePaid())
            ->assertStatus(200)
            ->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, WebhookEvent::count());
        Queue::assertPushed(ProcessWebhookEvent::class, 1);
    }

    public function test_same_event_id_from_different_sources_is_not_a_duplicate(): void
    {
        Queue::fake();
        config(['webhooks.sources.globex' => ['secrets' => ['test-secret-new']]]);

        $this->postWebhook($this->invoicePaid(), source: 'acme')->assertStatus(202);
        $this->postWebhook($this->invoicePaid(), source: 'globex')->assertStatus(202);

        $this->assertSame(2, WebhookEvent::count());
    }

    public function test_end_to_end_with_sync_queue_applies_the_side_effect_once(): void
    {
        $this->postWebhook($this->invoicePaid(amount: 4200))->assertStatus(202);
        $this->postWebhook($this->invoicePaid(amount: 4200))->assertStatus(200);

        $this->assertSame(1, Invoice::count());
        $invoice = Invoice::firstOrFail();
        $this->assertSame(4200, $invoice->amount_cents);
        $this->assertSame('USD', $invoice->currency);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::firstOrFail()->status);
    }

    public function test_applying_the_same_event_again_keeps_the_payment_time(): void
    {
        $this->postWebhook($this->invoicePaid())->assertStatus(202);
        $paidAt = Invoice::firstOrFail()->paid_at;

        $this->travel(1)->hours();
        app(InvoicePaidHandler::class)->handle(WebhookEvent::firstOrFail());

        $this->assertEquals($paidAt, Invoice::firstOrFail()->paid_at);
    }

    public function test_invalid_payload_shape_is_rejected_with_422(): void
    {
        $this->postWebhook(['type' => 'invoice.paid'])->assertStatus(422);
    }
}
