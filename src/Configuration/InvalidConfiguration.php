<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Configuration;

use RuntimeException;

/**
 * A variable of the deployment is missing or not valid. The runtime does not start.
 */
final class InvalidConfiguration extends RuntimeException
{
    public static function runtimeContext(string $variable): self
    {
        return new self('The runtime did not give a valid ' . $variable . ' to the kernel.');
    }

    public static function instanceId(): self
    {
        return new self(
            'Set PLATFORM_INSTANCE_ID to the identifier of this installation: 1 to 64 characters of letters, '
            . 'digits, ".", "_" and "-". Each event carries it as "source".',
        );
    }

    public static function deliveryTls(): self
    {
        return new self(
            'Set PLATFORM_TLS_CERTIFICATE, PLATFORM_TLS_KEY and PLATFORM_TLS_CLIENT_CA for the delivery worker: '
            . 'it sends the events with mutual TLS. Without the three files it starts only with '
            . 'PLATFORM_DEV_API_WITHOUT_MTLS=1 (development).',
        );
    }

    /**
     * The text names the variable and never its value.
     */
    public static function secretKey(): self
    {
        return new self(
            'Set PLATFORM_SECRET_KEY to the secret key of this installation: 64 hexadecimal characters in lower '
            . 'case (for example from "openssl rand -hex 32"). It encrypts the signing keys of the plugins in the '
            . 'database. Keep it: without it the signing keys cannot be read.',
        );
    }
}
