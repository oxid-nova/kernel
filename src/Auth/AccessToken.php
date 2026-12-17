<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

use DateTimeImmutable;

/**
 * A stored access token with the certificate of its client, and whether that client is active.
 */
final readonly class AccessToken
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $id,
        public string $clientId,
        public string $certificateFingerprint,
        public array $scopes,
        public DateTimeImmutable $expiresAt,
        public bool $clientIsActive,
    ) {
    }

    /**
     * A token is valid only together with the certificate of the client that it was issued to, and only
     * while that client is active.
     */
    public function isValidFor(?string $fingerprint, DateTimeImmutable $now): bool
    {
        return $this->clientIsActive
            && $fingerprint !== null
            && hash_equals($this->certificateFingerprint, $fingerprint)
            && $this->expiresAt > $now;
    }

    /**
     * @param list<string> $scopes
     */
    public function holds(array $scopes): bool
    {
        return array_diff($scopes, $this->scopes) === [];
    }
}
