<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Delivery;

use OxidNova\Kernel\Delivery\Signature;
use PHPUnit\Framework\TestCase;

/**
 * The header "X-Platform-Signature" of the public contract: "sha256=" and the HMAC-SHA256 of the request
 * body in hexadecimal form.
 */
final class SignatureTest extends TestCase
{
    /**
     * The first test case of RFC 4231 for HMAC-SHA256, with the key and the data as text.
     */
    public function testSignatureIsTheHmacOfTheBodyAsTheContractWritesIt(): void
    {
        $signature = Signature::sign('Hi There', str_repeat("\x0b", 20));

        self::assertSame('sha256=b0344c61d8db38535ca8afceaf0bf12b881dc200c9833da726e9376c2e32cff7', $signature);
        self::assertMatchesRegularExpression('/^sha256=[0-9a-f]{64}$/', $signature);
    }

    public function testAnotherBodyOrAnotherKeyGivesAnotherSignature(): void
    {
        $signature = Signature::sign('{"id":"1"}', 'key');

        self::assertNotSame($signature, Signature::sign('{"id":"2"}', 'key'));
        self::assertNotSame($signature, Signature::sign('{"id":"1"}', 'another key'));
    }
}
