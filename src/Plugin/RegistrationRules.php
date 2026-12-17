<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Plugin;

use OxidNova\PlatformContracts\Api\SchemaError;

/**
 * The rules for a registration that the schema of the contract does not hold: the lengths that the
 * registry can save (the contract states them as text), and the failure modes that the platform uses.
 */
final readonly class RegistrationRules
{
    /** Field => the number of characters that the registry holds. */
    private const array LIMITS = ['name' => 190, 'version' => 64];
    private const string UNUSED_MODE = 'The platform does not use this failure mode for the hook. Leave the field out.';

    /**
     * @param array<array-key, mixed> $registration a request body that agrees with the contract
     *
     * @return list<SchemaError> the refused fields; empty when all rules hold
     */
    public static function refusals(array $registration): array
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

        return $refusals;
    }
}
