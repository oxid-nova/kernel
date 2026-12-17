<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Kernel;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Errors of the REST API are RFC 9457 problem details that agree with "schemas/common/error.json".
 */
final class ProblemDetailsTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::giveToKernel(TestDatabase::url());
    }

    public function testUnknownPathIsAProblemWithStatus404(): void
    {
        $response = $this->runtime()->handle(Request::create('/v1/nothing-here?token=4711'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('', Contract::problemErrors($response));
        self::assertStringNotContainsString('nothing-here', (string) $response->getContent());
        self::assertStringNotContainsString('4711', (string) $response->getContent());
    }

    public function testWrongMethodIsAProblemWithStatus405(): void
    {
        $response = $this->runtime()->handle(Request::create('/v1/health', 'POST'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->headers->get('Allow'));
        self::assertSame('', Contract::problemErrors($response));
    }

    public function testPathWithoutTheVersionPrefixIsNotServed(): void
    {
        $response = $this->runtime()->handle(Request::create('/health'));

        self::assertSame(404, $response->getStatusCode());
    }

    /**
     * A runtime after its container start: the audit log needs its table.
     */
    private function runtime(): Kernel
    {
        $project = FixtureProject::create();
        $project->migrate();

        return $project->kernel();
    }
}
