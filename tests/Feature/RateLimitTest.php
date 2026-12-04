<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_source_is_limited_after_its_budget_and_other_sources_are_not(): void
    {
        Queue::fake();
        config(['webhooks.sources.globex' => ['secrets' => ['test-secret-new']]]);

        // phpunit.xml sets the budget to 5 per minute.
        for ($i = 1; $i <= 5; $i++) {
            $this->postWebhook($this->invoicePaid("evt_$i"))->assertStatus(202);
        }

        $this->postWebhook($this->invoicePaid('evt_6'))->assertStatus(429);
        $this->postWebhook($this->invoicePaid('evt_1'), source: 'globex')->assertStatus(202);
    }

    public function test_unsigned_traffic_does_not_consume_the_budget(): void
    {
        Queue::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->postWebhook($this->invoicePaid("bad_$i"), secret: 'wrong')->assertStatus(401);
        }

        $this->postWebhook($this->invoicePaid('good_1'))->assertStatus(202);
    }
}
