<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ".env.dist" names every variable that the code and the image of this package read (engineering
 * requirements, "Secrets"; requirements review after sprint 05, finding F-3).
 */
final class EnvironmentFileTest extends TestCase
{
    /** Set by the web server or by PHP itself, not by the deployment. */
    private const array NOT_OF_THE_DEPLOYMENT = [
        'HOME',
        'COMPOSER_HOME',
        'COMPOSER_NO_INTERACTION',
        'XDG_CONFIG_HOME',
        'XDG_DATA_HOME',
    ];

    public function testEachVariableThatThePackageReadsIsNamed(): void
    {
        $read = array_diff(self::variablesThatThePackageReads(), self::NOT_OF_THE_DEPLOYMENT);

        self::assertGreaterThan(8, count($read));
        self::assertSame([], array_values(array_diff($read, self::namedVariables())));
    }

    public function testFileHoldsNoVariableThatNothingReads(): void
    {
        $unread = array_diff(self::namedVariables(), self::variablesThatThePackageReads());

        self::assertSame([], array_values($unread));
    }

    /**
     * @return list<string>
     */
    private static function namedVariables(): array
    {
        preg_match_all('/^#?\s?([A-Z][A-Z0-9_]+)=/m', self::file('.env.dist'), $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return list<string>
     */
    private static function variablesThatThePackageReads(): array
    {
        $patterns = [
            'config/services.php' => '/env\((?:[a-z]+:)*([A-Z][A-Z0-9_]+)\)/',
            'bin/kernel' => "/context\['([A-Z][A-Z0-9_]+)'\]/",
            'docker/entrypoint.sh' => '/\$\{([A-Z][A-Z0-9_]+)[:}]/',
            'docker/Caddyfile' => '/\{\$([A-Z][A-Z0-9_]+)[:}]/',
            'docker/Caddyfile.without-mtls' => '/\{\$([A-Z][A-Z0-9_]+)[:}]/',
            'docker/php.ini' => '/\$\{([A-Z][A-Z0-9_]+)\}/',
            'docker/healthcheck.sh' => '/\$\{([A-Z][A-Z0-9_]+)[:}]/',
            'docker/Dockerfile' => '/^(?:ENV)?\s+([A-Z][A-Z0-9_]+)=/m',
        ];
        $variables = [];
        foreach ($patterns as $file => $pattern) {
            preg_match_all($pattern, self::file($file), $matches);
            $variables = [...$variables, ...$matches[1]];
        }

        return array_values(array_unique($variables));
    }

    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }
}
