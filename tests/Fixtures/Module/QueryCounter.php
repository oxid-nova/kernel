<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Fixtures\Module;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Tools\DsnParser;
use OxidNova\Kernel\Database\Engine;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Counts the statements that the kernel sends to the database. A test fixture: the count is static.
 */
final class QueryCounter extends AbstractLogger
{
    /** @var list<string> */
    private static array $statements = [];

    public static function connection(string $dsn): Connection
    {
        $engine = Engine::fromDsn($dsn);
        $parser = new DsnParser([$engine->value => $engine->driver()]);
        $configuration = (new Configuration())->setMiddlewares([new Middleware(new self())]);

        return DriverManager::getConnection($parser->parse($dsn), $configuration);
    }

    /**
     * @return list<string> the statements since the last call
     */
    public static function take(): array
    {
        $statements = self::$statements;
        self::$statements = [];

        return $statements;
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $sql = $context['sql'] ?? null;
        if (is_string($sql) && str_starts_with((string) $message, 'Executing')) {
            self::$statements[] = $sql;
        }
    }
}
