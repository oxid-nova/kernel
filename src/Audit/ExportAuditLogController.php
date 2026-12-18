<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use InvalidArgumentException;
use OxidNova\Kernel\Problem\ApiProblem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operation "exportAuditLog": one page of the audit log as NDJSON. While the response has the header
 * "X-Next-Cursor", the caller sends its value as "cursor" to get the next entries.
 */
final readonly class ExportAuditLogController
{
    private const int DEFAULT_LIMIT = 100;

    public function __construct(private AuditEntries $entries)
    {
    }

    public function __invoke(Request $request): Response
    {
        $limit = $request->query->get('limit');
        $range = ['options' => ['min_range' => 1, 'max_range' => AuditEntries::LARGEST_PAGE]];
        $size = $limit === null ? self::DEFAULT_LIMIT : filter_var($limit, FILTER_VALIDATE_INT, $range);
        if ($size === false) {
            throw ApiProblem::unprocessable('"limit" must be a number from 1 to ' . AuditEntries::LARGEST_PAGE . '.');
        }
        try {
            $since = ExportStart::parse($request->query->getString('since') ?: null);
            $page = $this->entries->page($request->query->getString('cursor') ?: null, $since, $size);
        } catch (InvalidArgumentException $refusal) {
            throw ApiProblem::unprocessable($refusal->getMessage());
        }
        $response = new Response($page->toNdjson(), 200, ['Content-Type' => 'application/x-ndjson']);
        if ($page->nextCursor !== null) {
            $response->headers->set('X-Next-Cursor', $page->nextCursor);
        }

        return $response;
    }
}
