<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Api;

use Closure;
use OxidNova\Kernel\Auth\Caller;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A call that changes state and accepts the header "Idempotency-Key" (architecture document, Appendix A.5).
 * With the key, the work runs one time for the client and the operation; each later call gets the first
 * result. Without the key, the work runs for each call.
 */
final readonly class IdempotentCall
{
    public function __construct(private IdempotencyKeys $keys)
    {
    }

    /**
     * @param string $subject what the call changes: the same key with a different subject is refused
     * @param Closure(): StoredResponse $work
     */
    public function run(Request $request, string $operation, string $subject, Closure $work): Response
    {
        $key = IdempotencyKeys::keyOf($request);
        if ($key === null) {
            return $work()->toResponse();
        }
        $clientId = Caller::ofRequest($request)->clientId;
        $result = $this->keys->begin($clientId, $operation, $key, $subject);
        if ($result === null) {
            $result = $work();
            $this->keys->complete($clientId, $operation, $key, $result);
        }

        return $result->toResponse();
    }
}
