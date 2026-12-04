<?php

namespace Tests\Feature;

use App\Models\WebhookEvent;
use App\Webhooks\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SignatureVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_signature_is_accepted_and_queued(): void
    {
        Queue::fake();

        $this->postWebhook($this->invoicePaid())
            ->assertStatus(202)
            ->assertJson(['status' => 'accepted', 'event_id' => 'evt_1']);

        $this->assertDatabaseHas('webhook_events', ['source' => 'acme', 'event_id' => 'evt_1', 'status' => 'received']);
    }

    public function test_previous_secret_is_still_accepted_during_rotation(): void
    {
        Queue::fake();

        $this->postWebhook($this->invoicePaid(), secret: 'test-secret-old')->assertStatus(202);
    }

    public function test_wrong_secret_is_rejected_and_nothing_is_stored(): void
    {
        $this->postWebhook($this->invoicePaid(), secret: 'not-a-secret')
            ->assertStatus(401)
            ->assertJson(['error' => 'invalid_signature']);

        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_tampered_body_is_rejected(): void
    {
        $payload = $this->invoicePaid();
        $good = Signature::compute('test-secret-new', time(), (string) json_encode($payload));
        $payload['data']['amount_cents'] = 1; // changed after signing

        $this->postWebhook($payload, signature: $good)->assertStatus(401);
    }

    public function test_stale_timestamp_is_rejected_even_with_a_correct_signature(): void
    {
        $this->postWebhook($this->invoicePaid(), timestamp: time() - 3600)
            ->assertStatus(401)
            ->assertJson(['error' => 'timestamp_outside_tolerance']);
    }

    public function test_missing_headers_are_rejected(): void
    {
        $this->postJson('/api/webhooks/acme', $this->invoicePaid())
            ->assertStatus(401)
            ->assertJson(['error' => 'missing_signature_headers']);
    }

    public function test_unknown_source_is_404(): void
    {
        $this->postWebhook($this->invoicePaid(), source: 'nobody')->assertStatus(404);
    }
}
