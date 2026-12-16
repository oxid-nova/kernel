<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration;

use OxidNova\Kernel\Tests\Fixtures\Module\LeakyModule;
use OxidNova\Kernel\Tests\Fixtures\Module\ResettableModule;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

/**
 * Worker mode: one kernel handles many requests. The same request, sent two times to one kernel, gives
 * the same response (architecture, section 8.3.3, rule 6). State that stays between requests breaks this.
 */
final class WorkerStateLeakTest extends TestCase
{
    protected function setUp(): void
    {
        TestDatabase::giveToKernel(TestDatabase::url());
    }

    public function testSameRequestTwiceGivesTheSameResponse(): void
    {
        $kernel = FixtureProject::create()->kernel();

        self::assertSame(self::fingerprint($kernel), self::fingerprint($kernel));
    }

    public function testStatefulServiceWithResetGivesTheSameResponse(): void
    {
        $kernel = FixtureProject::create()->withModule(ResettableModule::class)->kernel();

        $first = self::fingerprint($kernel);

        self::assertStringContainsString('x-fixture-seen: 1', $first);
        self::assertSame($first, self::fingerprint($kernel));
    }

    public function testTheComparisonFindsStateInAStaticProperty(): void
    {
        $kernel = FixtureProject::create()->withModule(LeakyModule::class)->kernel();

        self::assertNotSame(self::fingerprint($kernel), self::fingerprint($kernel));
    }

    /**
     * @return string the parts of the response that must not differ between two equal requests
     */
    private static function fingerprint(KernelInterface $kernel): string
    {
        $request = Request::create('/v1/health');
        $response = $kernel->handle($request);
        if ($kernel instanceof TerminableInterface) {
            $kernel->terminate($request, $response);
        }
        $headers = $response->headers->all();
        unset($headers['date']);
        ksort($headers);
        $lines = array_map(
            static fn (string $name, array $values): string => $name . ': ' . implode(', ', $values),
            array_keys($headers),
            $headers,
        );

        return $response->getStatusCode() . "\n" . implode("\n", $lines) . "\n\n" . $response->getContent();
    }
}
