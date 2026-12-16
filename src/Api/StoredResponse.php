<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The result of a request with an idempotency key, as the caller got it the first time.
 */
final readonly class StoredResponse
{
    public function __construct(public int $status, public string $body)
    {
    }

    public function toResponse(): JsonResponse
    {
        return JsonResponse::fromJsonString($this->body, $this->status);
    }
}
