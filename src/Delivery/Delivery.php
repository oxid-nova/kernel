<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

/**
 * One event that the worker took for one plugin, with the data of the request to the merchant application.
 */
final readonly class Delivery
{
    /**
     * @param string $url the address of the merchant application that receives the events of the plugin
     * @param string $body the event as JSON
     * @param int $attempts the number of times that the event was sent and not accepted
     * @param string $sealedKey the signing key of the plugin, encrypted
     */
    public function __construct(
        public int $id,
        public string $url,
        public string $body,
        public int $attempts,
        public string $sealedKey,
    ) {
    }
}
