<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use DateTimeImmutable;

/**
 * The oldest waiting event of one enabled plugin, with the address and the signing key of its receiver.
 */
final readonly class NextEvent
{
    /**
     * @param string $url the address of the merchant application that receives the events of the plugin
     * @param string $sealedKey the signing key of the plugin, encrypted
     */
    public function __construct(
        public int $deliveryId,
        public DateTimeImmutable $waitsSince,
        public string $url,
        public string $sealedKey,
    ) {
    }
}
