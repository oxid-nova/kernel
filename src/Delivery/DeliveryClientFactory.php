<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use OxidNova\Kernel\Configuration\InvalidConfiguration;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Makes the HTTP client for the requests from the platform to the merchant applications (architecture
 * document, section 16.3.3 rule 4: mutual TLS in both directions).
 */
final readonly class DeliveryClientFactory
{
    /** Seconds until a request without an answer counts as "not accepted" (owner decision 2026-12-18, provisional). */
    private const float TIMEOUT = 5.0;

    /**
     * With the three files the platform presents its certificate, and accepts only a merchant application
     * with a certificate of the authority. A worker without all three files does not start. The exception
     * is the development override: the client then uses the defaults of the system.
     *
     * @param string|null $certificate PLATFORM_TLS_CERTIFICATE
     * @param string|null $key PLATFORM_TLS_KEY
     * @param string|null $authority PLATFORM_TLS_CLIENT_CA
     * @param bool $withoutMutualTls PLATFORM_DEV_API_WITHOUT_MTLS
     *
     * @throws InvalidConfiguration
     */
    public function create(
        ?string $certificate,
        ?string $key,
        ?string $authority,
        bool $withoutMutualTls,
    ): HttpClientInterface {
        $options = ['timeout' => self::TIMEOUT, 'max_duration' => self::TIMEOUT, 'max_redirects' => 0];
        if ((string) $certificate !== '' && (string) $key !== '' && (string) $authority !== '') {
            $files = ['local_cert' => $certificate, 'local_pk' => $key, 'cafile' => $authority];

            return HttpClient::create($options + $files);
        }
        if (!$withoutMutualTls) {
            throw InvalidConfiguration::deliveryTls();
        }

        return HttpClient::create($options);
    }
}
