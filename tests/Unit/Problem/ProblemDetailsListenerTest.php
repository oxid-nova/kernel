<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Unit\Problem;

use OxidNova\Kernel\Problem\ProblemDetailsListener;
use OxidNova\Kernel\Tests\Support\Contract;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Each error leaves the kernel as RFC 9457 problem details. The body and the log hold no stack trace and
 * no data of the request or of the failure.
 */
final class ProblemDetailsListenerTest extends TestCase
{
    /** @var list<string> */
    private array $log = [];

    public function testUnexpectedFailureIsAProblemWithStatus500(): void
    {
        $event = $this->handle(new RuntimeException('SQLSTATE[HY000] password=s3cret-value for customer 4711'));
        $response = $event->getResponse();

        self::assertNotNull($response);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('', Contract::violationsOfProblem($response));
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500],
            json_decode((string) $response->getContent(), true),
        );
    }

    public function testNeitherBodyNorLogShowTheFailureTextOrAStackTrace(): void
    {
        $event = $this->handle(new RuntimeException('SQLSTATE[HY000] password=s3cret-value for customer 4711'));
        $visible = $event->getResponse()?->getContent() . implode("\n", $this->log);

        self::assertStringNotContainsString('s3cret-value', $visible);
        self::assertStringNotContainsString('4711', $visible);
        self::assertStringNotContainsString('#0', $visible);
        self::assertStringNotContainsString(__FILE__, $visible);
    }

    public function testFailureIsLoggedWithItsClassAndStatus(): void
    {
        $this->handle(new RuntimeException('text'));

        self::assertCount(1, $this->log);
        self::assertStringContainsString('error: ', $this->log[0]);
        self::assertStringContainsString(RuntimeException::class, $this->log[0]);
        self::assertStringContainsString('500', $this->log[0]);
    }

    public function testHttpFailureKeepsItsStatusAndHeaders(): void
    {
        $response = $this->handle(new MethodNotAllowedHttpException(['GET']))->getResponse();

        self::assertNotNull($response);
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->headers->get('Allow'));
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    private function handle(\Throwable $failure): ExceptionEvent
    {
        $logger = new class ($this->log) extends AbstractLogger {
            /**
             * @param list<string> $lines
             */
            public function __construct(private array &$lines)
            {
            }

            /**
             * @param mixed[] $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->lines[] = (is_string($level) ? $level : '') . ': ' . $message . ' ' . json_encode($context);
            }
        };
        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, Request::create('/v1/orders?token=4711'), 1, $failure);
        (new ProblemDetailsListener($logger))($event);

        return $event;
    }
}
