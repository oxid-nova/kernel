<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The export of the audit log for the operator: all entries, oldest first, one JSON object for each line.
 * Send the output into a file: vendor/bin/kernel audit:export > audit.ndjson
 */
#[AsCommand('audit:export', 'Writes the audit log as NDJSON, oldest entry first.')]
final readonly class ExportAuditLogCommand
{
    public function __construct(private AuditEntries $entries)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Only entries at or after this time (ISO 8601 with a time zone).')]
        ?string $since = null,
    ): int {
        $start = ExportStart::parse($since);
        $cursor = null;
        do {
            $page = $this->entries->page($cursor, $start, AuditEntries::LARGEST_PAGE);
            $output->write($page->toNdjson(), false, OutputInterface::OUTPUT_RAW);
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        return Command::SUCCESS;
    }
}
