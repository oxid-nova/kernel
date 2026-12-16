<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use LogicException;
use stdClass;

/**
 * A registered merchant module. The platform never loads its code: the plugin is this registration.
 */
final readonly class Plugin
{
    private const string STATE_INSTALLED = 'installed';

    /**
     * @param array<array-key, mixed> $manifest as the merchant application sent it
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $state,
        public string $baseUrl,
        public array $manifest,
    ) {
    }

    /**
     * A new plugin from a registration request that agrees with the contract.
     *
     * @param array<array-key, mixed> $request the request body of the operation "registerPlugin"
     */
    public static function installed(array $request): self
    {
        $manifest = $request['manifest'] ?? null;

        return new self(
            bin2hex(random_bytes(16)),
            self::text($request, 'name'),
            self::text($request, 'version'),
            self::STATE_INSTALLED,
            self::text($request, 'base_url'),
            is_array($manifest) ? $manifest : [],
        );
    }

    /**
     * @return array<string, mixed> the schema "Plugin" of the public contract
     */
    public function toContract(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'version' => $this->version,
            'state' => $this->state,
            'base_url' => $this->baseUrl,
            'manifest' => $this->manifest === [] ? new stdClass() : $this->manifest,
        ];
    }

    /**
     * @param array<array-key, mixed> $request
     */
    private static function text(array $request, string $field): string
    {
        $value = $request[$field] ?? null;

        return is_string($value) ? $value : throw new LogicException('The request was not checked: ' . $field);
    }
}
