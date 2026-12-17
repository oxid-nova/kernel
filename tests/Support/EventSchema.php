<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use Composer\InstalledVersions;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

/**
 * Checks an event against its JSON Schema in oxid-nova/platform-contracts.
 */
final class EventSchema
{
    private const string BASE_URI = 'https://contracts.test/';

    /**
     * @param string $schema the file below "schemas", for example "events/plugin.state_changed.v1.json"
     *
     * @return string the errors of the JSON text against the schema; empty when valid
     */
    public static function errors(string $schema, string $json): string
    {
        $contracts = InstalledVersions::getInstallPath('oxid-nova/platform-contracts');
        if ($contracts === null) {
            throw new RuntimeException('oxid-nova/platform-contracts is not installed.');
        }
        $validator = new Validator();
        $validator->resolver()?->registerPrefix(self::BASE_URI, $contracts . '/schemas');
        $event = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        $error = $validator->validate($event, self::BASE_URI . $schema)->error();

        return $error === null ? '' : (string) json_encode((new ErrorFormatter())->format($error));
    }
}
