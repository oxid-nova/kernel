<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Event;

use OxidNova\Kernel\Event\Transport;
use OxidNova\Kernel\Event\UnsupportedTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The transport DSN of the deployment selects the transport (architecture document, section 17.1).
 */
final class TransportTest extends TestCase
{
    #[DataProvider('supported')]
    public function testDsnSelectsTheTransport(string $dsn, Transport $transport): void
    {
        self::assertSame($transport, Transport::ofDsn($dsn));
    }

    /**
     * @return iterable<string, array{string, Transport}>
     */
    public static function supported(): iterable
    {
        yield 'database' => ['doctrine://default', Transport::Doctrine];
        yield 'RabbitMQ' => ['amqp://user:password@broker:5672/%2f', Transport::Amqp];
        yield 'RabbitMQ with TLS' => ['amqps://user:password@broker:5671/%2f', Transport::Amqp];
    }

    public function testOtherTransportIsRefusedWithoutTheTextOfTheDsn(): void
    {
        try {
            Transport::ofDsn('redis://user:hidden@cache:6379');
            self::fail('The transport was accepted.');
        } catch (UnsupportedTransport $refusal) {
            self::assertStringContainsString('"redis"', $refusal->getMessage());
            self::assertStringNotContainsString('hidden', $refusal->getMessage());
        }
    }

    public function testValueOfTheContractIsTheNameOfTheTransport(): void
    {
        self::assertSame(['doctrine', 'amqp'], [Transport::Doctrine->value, Transport::Amqp->value]);
    }
}
