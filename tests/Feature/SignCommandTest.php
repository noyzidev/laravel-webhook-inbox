<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SignCommandTest extends TestCase
{
    public function test_sign_command_prints_headers(): void
    {
        $this->assertSame(0, Artisan::call('webhooks:sign', ['source' => 'acme', 'body' => '{}']));
        $this->assertStringContainsString('X-Webhook-Signature: v1=', Artisan::output());
    }

    public function test_sign_command_fails_without_a_secret(): void
    {
        config(['webhooks.sources.empty' => ['secrets' => []]]);

        $this->assertSame(1, Artisan::call('webhooks:sign', ['source' => 'empty', 'body' => '{}']));
    }
}
