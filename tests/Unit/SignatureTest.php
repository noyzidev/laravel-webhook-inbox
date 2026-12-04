<?php

namespace Tests\Unit;

use App\Webhooks\Signature;
use PHPUnit\Framework\TestCase;

class SignatureTest extends TestCase
{
    public function test_signature_is_stable_and_versioned(): void
    {
        $sig = Signature::compute('secret', 1700000000, '{"a":1}');

        $this->assertSame($sig, Signature::compute('secret', 1700000000, '{"a":1}'));
        $this->assertStringStartsWith('v1=', $sig);
    }

    public function test_changing_body_secret_or_timestamp_changes_the_signature(): void
    {
        $base = Signature::compute('secret', 1700000000, '{"a":1}');

        $this->assertNotSame($base, Signature::compute('secret', 1700000000, '{"a":2}'));
        $this->assertNotSame($base, Signature::compute('other', 1700000000, '{"a":1}'));
        $this->assertNotSame($base, Signature::compute('secret', 1700000001, '{"a":1}'));
    }

    public function test_any_configured_secret_may_validate(): void
    {
        $sig = Signature::compute('old', 1700000000, 'body');

        $this->assertTrue(Signature::isValid(['new', 'old'], 1700000000, 'body', $sig));
        $this->assertFalse(Signature::isValid(['new'], 1700000000, 'body', $sig));
        $this->assertFalse(Signature::isValid([], 1700000000, 'body', $sig));
    }
}
