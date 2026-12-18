<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use SensitiveParameter;

/**
 * The transport that the transport DSN of this deployment selects (MESSENGER_TRANSPORT_DSN).
 */
final readonly class SelectedTransport
{
    public function __construct(#[SensitiveParameter] private string $dsn)
    {
    }

    public function transport(): Transport
    {
        return Transport::ofDsn($this->dsn);
    }

    public function queue(MessengerTable $messengerTable, OutboxTable $outboxTable): Queue
    {
        return $this->transport()->queue($messengerTable, $outboxTable);
    }

    public function bus(MessengerBus $messengerBus, BrokerBus $brokerBus): Bus
    {
        return $this->transport()->bus($messengerBus, $brokerBus);
    }
}
