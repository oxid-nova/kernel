<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

/**
 * The hooks that a plugin handles, from the "hooks" list of its manifest, with the failure mode of each
 * (architecture document, section 10.2.3; owner decision 2026-12-17).
 */
final readonly class HookRegistrations
{
    /** The platform never continues without the answer of the payment provider. */
    private const array ALWAYS_CLOSED = ['checkout.payment.start', 'payment.capture', 'payment.void', 'payment.refund'];

    /** The merchant selects the failure mode of these hooks in the registration. The default is "open". */
    private const array AS_REGISTERED = ['checkout.cart.validate', 'checkout.order.before_place'];

    /**
     * @param array<string, bool> $closedByHook hook name with version => the failure mode is "closed"
     */
    private function __construct(private array $closedByHook)
    {
    }

    /**
     * @param array<array-key, mixed> $manifest a manifest that agrees with the manifest schema
     */
    public static function ofManifest(array $manifest): self
    {
        $closedByHook = [];
        foreach (is_array($manifest['hooks'] ?? null) ? $manifest['hooks'] : [] as $registration) {
            $hook = is_array($registration) ? ($registration['hook'] ?? null) : null;
            if (is_string($hook) && is_array($registration)) {
                $closedByHook[$hook] = self::isClosed($hook, $registration['failure_mode'] ?? null);
            }
        }

        return new self($closedByHook);
    }

    /**
     * @return list<string> each hook of the plugin, as name with version
     */
    public function all(): array
    {
        return array_keys($this->closedByHook);
    }

    /**
     * @return list<string> the hooks of the plugin with the failure mode "closed"
     */
    public function closed(): array
    {
        return array_keys(array_filter($this->closedByHook));
    }

    private static function isClosed(string $hook, mixed $registeredMode): bool
    {
        $name = explode('@', $hook)[0];
        if (in_array($name, self::ALWAYS_CLOSED, true)) {
            return true;
        }

        return in_array($name, self::AS_REGISTERED, true) && $registeredMode === 'closed';
    }
}
