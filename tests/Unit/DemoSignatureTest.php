<?php

namespace Tests\Unit;

use App\Modules\Webhooks\DemoSignature;
use PHPUnit\Framework\TestCase;

/**
 * Cover the synthetic signature format separately from HTTP.
 */
final class DemoSignatureTest extends TestCase
{
    public function test_the_wire_signature_binds_the_timestamp_and_every_body_byte(): void
    {
        $timestamp = '1797321600';
        $body = '{"id":"demo_vector"}';
        $secret = 'synthetic-test-key';
        $signature = DemoSignature::sign($timestamp, $body, $secret);

        $this->assertSame('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature);
        $this->assertNotSame($signature, DemoSignature::sign('1797321601', $body, $secret));
        $this->assertNotSame($signature, DemoSignature::sign($timestamp, $body."\n", $secret));
    }
}
