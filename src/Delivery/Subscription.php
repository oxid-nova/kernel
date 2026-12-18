<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

/**
 * One entry of the "events" list of a manifest: the event, and what the platform does with it while the
 * plugin is disabled (architecture document, section 9.6.4 rule 3).
 */
final readonly class Subscription
{
    public const string KEEP = 'keep';
    public const string DISCARD = 'discard';

    private function __construct(public string $event, public int $version, public string $onDisabled)
    {
    }

    /**
     * @param array<array-key, mixed> $manifest a manifest that agrees with the manifest schema
     *
     * @return list<self> one subscription for each event; a later entry of the same event replaces the earlier
     */
    public static function ofManifest(array $manifest): array
    {
        $subscriptions = [];
        foreach (is_array($manifest['events'] ?? null) ? $manifest['events'] : [] as $entry) {
            $name = is_array($entry) ? ($entry['event'] ?? null) : $entry;
            $onDisabled = is_array($entry) ? ($entry['on_disabled'] ?? null) : null;
            if (is_string($name)) {
                [$event, $version] = explode('@', $name) + [1 => '0'];
                $mode = $onDisabled === self::DISCARD ? self::DISCARD : self::KEEP;
                $subscription = new self($event, (int) $version, $mode);
                // The key is the name with the version as a number: "@01" and "@1" are one event.
                $subscriptions[$subscription->name()] = $subscription;
            }
        }

        return array_values($subscriptions);
    }

    /**
     * @return string the event as the manifest names it: "<name>@<version>"
     */
    public function name(): string
    {
        return $this->event . '@' . $this->version;
    }
}
