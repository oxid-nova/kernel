<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Health;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * GET /v1/health of the public contract (operation "getHealth").
 */
final readonly class HealthController
{
    private const array API_VERSIONS = ['v1'];

    public function __construct(
        private HealthCheck $check,
        private string $kernelVersion,
        private ?string $domainVersion,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $report = $this->check->report();
        $body = [
            'status' => $report->status->value,
            'kernel_version' => $this->kernelVersion,
            'domain_version' => $this->domainVersion,
            'api_versions' => self::API_VERSIONS,
            'queue' => $report->queue?->toContract(),
            'delivery' => $report->delivery?->toContract(),
        ];

        // A runtime without a domain module has no domain version, and a runtime that cannot read its
        // database has no metrics: the field is left out.
        return new JsonResponse(array_filter($body, static fn (mixed $value): bool => $value !== null));
    }
}
