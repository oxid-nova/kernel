<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use RuntimeException;

/**
 * The transport DSN names a transport that the platform does not support. The runtime does not start.
 */
final class UnsupportedTransport extends RuntimeException
{
    /**
     * Only the scheme is in the text: a DSN can hold a password.
     */
    public static function scheme(string $scheme): self
    {
        return new self(sprintf(
            'MESSENGER_TRANSPORT_DSN names the transport "%s". The platform supports "doctrine://default" '
            . '(the database of the runtime) and "amqp://" or "amqps://" (RabbitMQ).',
            $scheme,
        ));
    }
}
