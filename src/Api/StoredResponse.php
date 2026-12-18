<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The result of a request with an idempotency key, as the caller got it the first time.
 */
final readonly class StoredResponse
{
    public function __construct(public int $status, public string $body)
    {
    }

    /**
     * @param array<mixed> $data the JSON object of the response
     */
    public static function json(int $status, array $data): self
    {
        return new self($status, json_encode($data, JSON_THROW_ON_ERROR));
    }

    public static function empty(): self
    {
        return new self(204, '');
    }

    public function toResponse(): Response
    {
        return $this->body === ''
            ? new Response('', $this->status)
            : JsonResponse::fromJsonString($this->body, $this->status);
    }
}
