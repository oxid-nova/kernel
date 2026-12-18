<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

/**
 * The environment variables that the next kernel reads, as a deployment sets them. "phpunit.xml.dist"
 * gives the values of a valid installation; a test changes one and restores all in its tear-down.
 */
final class Environment
{
    public const string INSTANCE = 'PLATFORM_INSTANCE_ID';
    public const string TRANSPORT = 'MESSENGER_TRANSPORT_DSN';
    public const string SECRET_KEY = 'PLATFORM_SECRET_KEY';
    /** Development only: with "1" a plugin can have a base URL that uses http. */
    public const string WITHOUT_MTLS = 'PLATFORM_DEV_API_WITHOUT_MTLS';

    /** @var array<string, string|null> the values before the first change of a test */
    private static array $before = [];

    public static function set(string $name, ?string $value): void
    {
        if (!array_key_exists($name, self::$before)) {
            self::$before[$name] = is_string($_ENV[$name] ?? null) ? $_ENV[$name] : null;
        }
        self::write($name, $value);
    }

    public static function restore(): void
    {
        foreach (self::$before as $name => $value) {
            self::write($name, $value);
        }
        self::$before = [];
    }

    /**
     * @return array<string, string> the variables for a process that the test starts
     */
    public static function forProcess(): array
    {
        $variables = ['DATABASE_URL' => TestDatabase::url(), 'APP_ENV' => 'test', 'APP_DEBUG' => '0'];
        foreach ([self::INSTANCE, self::TRANSPORT, self::SECRET_KEY, self::WITHOUT_MTLS] as $name) {
            if (is_string($_ENV[$name] ?? null)) {
                $variables[$name] = $_ENV[$name];
            }
        }

        return $variables + ['PATH' => (string) getenv('PATH')];
    }

    private static function write(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }
}
