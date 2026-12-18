<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

/**
 * The states of one delivery: an event for one plugin.
 */
enum DeliveryState: string
{
    /** Not accepted yet. It is sent when its plugin is enabled and its time came. */
    case Waiting = 'waiting';
    /** The merchant application accepted it. */
    case Delivered = 'delivered';
    /** Not accepted after the last retry (architecture document, section 17.3 rule 5). The operator decides. */
    case Dead = 'dead';
}
