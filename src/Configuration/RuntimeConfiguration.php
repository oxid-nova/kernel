<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Configuration;

use OxidNova\Kernel\Event\SelectedTransport;
use OxidNova\Kernel\Event\UnsupportedTransport;

/**
 * The variables of the deployment that the runtime checks at container start, before the migrations.
 */
final readonly class RuntimeConfiguration
{
    private const string INSTANCE_ID = '/^[A-Za-z0-9._-]{1,64}$/D';

    public function __construct(private ?string $instanceId, private SelectedTransport $selected)
    {
    }

    /**
     * @throws InvalidConfiguration|UnsupportedTransport
     */
    public function assertValid(): void
    {
        if ($this->instanceId === null || preg_match(self::INSTANCE_ID, $this->instanceId) !== 1) {
            throw InvalidConfiguration::instanceId();
        }
        $this->selected->transport();
    }
}
