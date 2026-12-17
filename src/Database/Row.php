<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Database;

use LogicException;

/**
 * One row of a query result, with typed access to its columns. The database drivers give each value as a
 * string, an integer or null.
 */
final readonly class Row
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values)
    {
    }

    /**
     * @param array<string, mixed>|false $values the result of a fetch
     */
    public static function orNull(array|false $values): ?self
    {
        return $values === false ? null : new self($values);
    }

    public function string(string $column): string
    {
        $value = $this->values[$column] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new LogicException(sprintf('The column "%s" holds no text.', $column));
        }

        return (string) $value;
    }

    public function stringOrNull(string $column): ?string
    {
        return ($this->values[$column] ?? null) === null ? null : $this->string($column);
    }

    public function integer(string $column): int
    {
        $value = $this->values[$column] ?? null;
        if (!is_numeric($value)) {
            throw new LogicException(sprintf('The column "%s" holds no number.', $column));
        }

        return (int) $value;
    }
}
