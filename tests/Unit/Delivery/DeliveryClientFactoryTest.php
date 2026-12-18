<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Delivery;

use OxidNova\Kernel\Configuration\InvalidConfiguration;
use OxidNova\Kernel\Delivery\DeliveryClientFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The worker sends an event only with mutual TLS (architecture document, section 16.2). A worker that has
 * not all three TLS files does not start: there is no delivery with less security than the configuration
 * names (engineering requirements, "No fallback").
 */
final class DeliveryClientFactoryTest extends TestCase
{
    /**
     * @param array{string|null, string|null, string|null} $files
     */
    #[DataProvider('incompleteFiles')]
    public function testWorkerWithoutAllTlsFilesDoesNotStart(array $files): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('PLATFORM_TLS_CERTIFICATE');

        (new DeliveryClientFactory())->create($files[0], $files[1], $files[2], false);
    }

    /**
     * @return iterable<string, array{array{string|null, string|null, string|null}}>
     */
    public static function incompleteFiles(): iterable
    {
        yield 'no file' => [[null, null, null]];
        yield 'no authority' => [['/tls/server.pem', '/tls/server.key', null]];
        yield 'no key' => [['/tls/server.pem', '', '/tls/ca.pem']];
    }

    public function testDevelopmentOverridePermitsAWorkerWithoutTheFiles(): void
    {
        $client = (new DeliveryClientFactory())->create(null, null, null, true);

        self::assertInstanceOf(HttpClientInterface::class, $client);
    }

    public function testWorkerWithAllFilesGetsAClient(): void
    {
        $client = (new DeliveryClientFactory())->create('/tls/server.pem', '/tls/server.key', '/tls/ca.pem', false);

        self::assertInstanceOf(HttpClientInterface::class, $client);
    }
}
