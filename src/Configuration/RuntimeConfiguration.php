<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Configuration;

use OxidNova\Kernel\Event\SelectedTransport;
use OxidNova\Kernel\Event\UnsupportedTransport;
use OxidNova\Kernel\Secret\SecretBox;
use SensitiveParameter;

/**
 * The variables of the deployment that the runtime checks at container start, before the migrations.
 */
final readonly class RuntimeConfiguration
{
    private const string INSTANCE_ID = '/^[A-Za-z0-9._-]{1,64}$/D';

    public function __construct(
        private ?string $instanceId,
        #[SensitiveParameter] private ?string $secretKey,
        private SelectedTransport $selected,
    ) {
    }

    /**
     * @throws InvalidConfiguration|UnsupportedTransport
     */
    public function assertValid(): void
    {
        if ($this->instanceId === null || preg_match(self::INSTANCE_ID, $this->instanceId) !== 1) {
            throw InvalidConfiguration::instanceId();
        }
        if ($this->secretKey === null || preg_match(SecretBox::KEY_FORMAT, $this->secretKey) !== 1) {
            throw InvalidConfiguration::secretKey();
        }
        $this->selected->transport();
    }
}
