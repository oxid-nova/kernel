<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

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
     * with a certificate of the authority. Without them (development, PLATFORM_DEV_API_WITHOUT_MTLS) the
     * client uses the defaults of the system.
     *
     * @param string|null $certificate PLATFORM_TLS_CERTIFICATE
     * @param string|null $key PLATFORM_TLS_KEY
     * @param string|null $authority PLATFORM_TLS_CLIENT_CA
     */
    public function create(?string $certificate, ?string $key, ?string $authority): HttpClientInterface
    {
        $options = ['timeout' => self::TIMEOUT, 'max_duration' => self::TIMEOUT, 'max_redirects' => 0];
        if ((string) $certificate !== '' && (string) $key !== '' && (string) $authority !== '') {
            $options += ['local_cert' => $certificate, 'local_pk' => $key, 'cafile' => $authority];
        }

        return HttpClient::create($options);
    }
}
