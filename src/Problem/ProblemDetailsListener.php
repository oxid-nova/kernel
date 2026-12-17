<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Problem;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Turns each failure of a request into RFC 9457 problem details ("schemas/common/error.json").
 *
 * The text of a failure can hold request data, SQL or a DSN. Thus, the response and the log get only the
 * class of the failure and the status, never its text or its stack trace. An ApiProblem is the exception:
 * its texts are fixed, and the caller needs them.
 */
final readonly class ProblemDetailsListener
{
    private const string CONTENT_TYPE = 'application/problem+json';

    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $failure = $event->getThrowable();
        $isHttpFailure = $failure instanceof HttpExceptionInterface;
        $status = $isHttpFailure ? $failure->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $headers = $isHttpFailure ? $failure->getHeaders() : [];
        $context = ['class' => $failure::class, 'status' => $status];
        if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $this->logger->error('Request failed with {class}, status {status}.', $context);
        }
        $titles = Response::$statusTexts;
        $problem = ['type' => 'about:blank', 'title' => $titles[$status] ?? 'Error', 'status' => $status];
        $problem += $failure instanceof ApiProblem ? $failure->members() : [];
        $headers = ['Content-Type' => self::CONTENT_TYPE] + $headers;

        $event->setResponse(new JsonResponse($problem, $status, $headers));
        $event->stopPropagation();
    }
}
