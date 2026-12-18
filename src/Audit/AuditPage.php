<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

/**
 * Entries of the audit log in the form of the export: one JSON object of the contract for each line.
 */
final readonly class AuditPage
{
    /**
     * @param list<string> $lines
     * @param string|null $nextCursor the cursor of the next entries; null after the newest entry
     */
    public function __construct(public array $lines, public ?string $nextCursor)
    {
    }

    public function toNdjson(): string
    {
        return $this->lines === [] ? '' : implode("\n", $this->lines) . "\n";
    }
}
