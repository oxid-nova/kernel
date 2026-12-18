<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\Kernel\Delivery\Subscription;
use OxidNova\PlatformContracts\Api\SchemaError;
use OxidNova\PlatformContracts\Event\EventCatalog;

/**
 * The rules for a registration that the schema of the contract does not hold: the lengths that the
 * registry can save (the contract states them as text), the failure modes that the platform uses, the
 * events to which a plugin can subscribe, and the address to which the platform sends.
 */
final readonly class RegistrationRules
{
    /** Field => the number of characters that the registry holds. */
    private const array LIMITS = ['name' => 190, 'version' => 64];
    private const string UNUSED_MODE = 'The platform does not use this failure mode for the hook. Leave the field out.';
    private const string UNKNOWN_EVENT = 'The platform has no event with this name and version.';
    private const string NO_ENDPOINT = 'A plugin with events needs the path that receives them.';
    private const string NOT_HTTPS = 'The platform sends to a merchant application only with https.';

    /**
     * @param bool $plainHttpPermitted development only (PLATFORM_DEV_API_WITHOUT_MTLS): a base URL can use http
     */
    public function __construct(private bool $plainHttpPermitted)
    {
    }

    /**
     * @param array<array-key, mixed> $registration a request body that agrees with the contract
     *
     * @return list<SchemaError> the refused fields; empty when all rules hold
     */
    public function refusals(array $registration): array
    {
        $refusals = [];
        foreach (self::LIMITS as $field => $limit) {
            $value = $registration[$field] ?? null;
            if (is_string($value) && mb_strlen($value) > $limit) {
                $refusals[] = new SchemaError('/' . $field, sprintf('The value has more than %d characters.', $limit));
            }
        }
        $manifest = is_array($registration['manifest'] ?? null) ? $registration['manifest'] : [];
        foreach (HookRegistrations::positionsOfUnusedModes($manifest) as $position) {
            $refusals[] = new SchemaError(sprintf('/manifest/hooks/%d/failure_mode', $position), self::UNUSED_MODE);
        }

        $ofTheAddress = $this->refusalsOfTheAddress($registration);

        return [...$refusals, ...$ofTheAddress, ...self::refusalsOfTheEvents($registration)];
    }

    /**
     * Mutual TLS in both directions (architecture document, section 16.3.3 rule 4).
     *
     * @param array<array-key, mixed> $registration
     *
     * @return list<SchemaError>
     */
    private function refusalsOfTheAddress(array $registration): array
    {
        $url = $registration['base_url'] ?? null;
        $scheme = is_string($url) ? strtolower((string) parse_url($url, PHP_URL_SCHEME)) : '';
        if ($scheme === 'https' || ($scheme === 'http' && $this->plainHttpPermitted)) {
            return [];
        }

        return [new SchemaError('/base_url', self::NOT_HTTPS)];
    }

    /**
     * @param array<array-key, mixed> $registration
     *
     * @return list<SchemaError>
     */
    private static function refusalsOfTheEvents(array $registration): array
    {
        $manifest = is_array($registration['manifest'] ?? null) ? $registration['manifest'] : [];
        $events = is_array($manifest['events'] ?? null) ? array_values($manifest['events']) : [];
        $refusals = $events === [] || isset($registration['events_endpoint'])
            ? []
            : [new SchemaError('/events_endpoint', self::NO_ENDPOINT)];
        $known = EventCatalog::names();
        foreach ($events as $position => $entry) {
            $name = Subscription::ofManifest(['events' => [$entry]])[0]->name();
            if (!in_array($name, $known, true)) {
                $pointer = sprintf('/manifest/events/%d', $position) . (is_array($entry) ? '/event' : '');
                $refusals[] = new SchemaError($pointer, self::UNKNOWN_EVENT);
            }
        }

        return $refusals;
    }
}
