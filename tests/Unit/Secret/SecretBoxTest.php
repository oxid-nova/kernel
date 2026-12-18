<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Secret;

use OxidNova\Kernel\Secret\SecretBox;
use PHPUnit\Framework\TestCase;
use OxidNova\Kernel\Secret\SecretNotReadable;

/**
 * A secret in the database is readable only with the secret key of the installation.
 */
final class SecretBoxTest extends TestCase
{
    public function testSealedSecretOpensWithTheSameKey(): void
    {
        $box = new SecretBox(self::key());

        $sealed = $box->seal('the signing key of a plugin');

        self::assertStringNotContainsString('signing', $sealed);
        self::assertSame('the signing key of a plugin', $box->open($sealed));
    }

    public function testSameSecretIsSealedDifferentlyEachTime(): void
    {
        $box = new SecretBox(self::key());

        self::assertNotSame($box->seal('secret'), $box->seal('secret'));
    }

    public function testSecretDoesNotOpenWithAnotherKey(): void
    {
        $sealed = (new SecretBox(self::key()))->seal('secret');

        $this->expectException(SecretNotReadable::class);
        $this->expectExceptionMessage('PLATFORM_SECRET_KEY');

        (new SecretBox(self::key()))->open($sealed);
    }

    public function testChangedTextDoesNotOpen(): void
    {
        $box = new SecretBox(self::key());
        $sealed = $box->seal('secret');
        $changed = substr($sealed, 0, -4) . (str_ends_with($sealed, 'AAAA') ? 'BBBB' : 'AAAA');

        $this->expectException(SecretNotReadable::class);

        $box->open($changed);
    }

    public function testTextThatIsNotSealedDoesNotOpen(): void
    {
        $this->expectException(SecretNotReadable::class);

        (new SecretBox(self::key()))->open('not sealed, and not base64 !');
    }

    public function testKeyFormatIsSixtyFourHexadecimalCharactersInLowerCase(): void
    {
        self::assertSame(1, preg_match(SecretBox::KEY_FORMAT, self::key()));
        self::assertSame(0, preg_match(SecretBox::KEY_FORMAT, strtoupper(str_repeat('ab', 32))));
        self::assertSame(0, preg_match(SecretBox::KEY_FORMAT, str_repeat('ab', 31)));
        self::assertSame(0, preg_match(SecretBox::KEY_FORMAT, str_repeat('ab', 32) . "\n"));
    }

    private static function key(): string
    {
        return bin2hex(random_bytes(32));
    }
}
