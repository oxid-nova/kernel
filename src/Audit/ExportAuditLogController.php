<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Audit;

use InvalidArgumentException;
use OxidNova\Kernel\Api\CheckedParameters;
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

    public function __construct(private AuditEntries $entries, private CheckedParameters $parameters)
    {
    }

    public function __invoke(Request $request): Response
    {
        $query = $this->parameters->checked($request);
        try {
            $since = ExportStart::parse($query->query('since'));
            $size = (int) ($query->query('limit') ?? self::DEFAULT_LIMIT);
            $page = $this->entries->page($query->query('cursor'), $since, $size);
        } catch (InvalidArgumentException $refusal) {
            throw ApiProblem::badRequest($refusal->getMessage());
        }
        $response = new Response($page->toNdjson(), 200, ['Content-Type' => 'application/x-ndjson']);
        if ($page->nextCursor !== null) {
            $response->headers->set('X-Next-Cursor', $page->nextCursor);
        }

        return $response;
    }
}
