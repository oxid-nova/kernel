<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Module;

use OxidNova\Kernel\Module\ModuleNotLoadable;
use OxidNova\Kernel\Tests\Fixtures\Module\KernelOperationModule;
use OxidNova\Kernel\Tests\Fixtures\Module\MissingAdapterModule;
use OxidNova\Kernel\Tests\Fixtures\Module\ProductModule;
use OxidNova\Kernel\Tests\Fixtures\Module\SecondProductModule;
use OxidNova\Kernel\Tests\Fixtures\Module\UnknownOperationModule;
use OxidNova\Kernel\Tests\Fixtures\Module\WrongAdapterModule;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\FixtureProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * A domain module implements an operation of the public API with an adapter (sprint 10, story C-2). The
 * kernel keeps the route, the authentication, the scope check and the error format.
 */
final class ModuleOperationTest extends TestCase
{
    public function testOperationOfAModuleAnswersWithTheBodyOfTheAdapter(): void
    {
        $response = self::get('/v1/products/KNOWN-1');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('getProduct', $response));
        self::assertSame('KNOWN-1', Contract::body($response)['sku']);
    }

    public function testResourceThatTheModuleDoesNotHaveIsAProblemWithStatus404(): void
    {
        $response = self::get('/v1/products/OTHER-1');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
    }

    public function testRequestThatTheModuleRefusesIsAProblemWithStatus400AndTheCause(): void
    {
        $response = self::get('/v1/products/KNOWN-1?view=full');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertStringContainsString('view', (string) $response->getContent());
    }

    /**
     * The kernel checks the path and query parameters against the contract. The adapter of the test module
     * answers 404 for this SKU: the status 400 shows that the adapter did not run.
     */
    public function testParameterThatTheContractRefusesIsAProblemWithStatus400BeforeTheModuleRuns(): void
    {
        $response = self::get('/v1/products/' . str_repeat('S', 65));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('', Contract::problemErrors($response));
        self::assertStringContainsString('sku', (string) $response->getContent());
    }

    public function testOperationThatNoModuleImplementsAnswers501(): void
    {
        self::assertSame(501, self::get('/v1/categories')->getStatusCode());
    }

    public function testKernelChecksTheScopeBeforeTheModuleRuns(): void
    {
        $api = Api::bootProject(FixtureProject::create()->withModule(ProductModule::class));
        $certificate = $api->client('other', 'plugins:read');

        $response = $api->send('GET', '/v1/products/KNOWN-1', $certificate, $api->token('other', $certificate));

        self::assertSame(403, $response->getStatusCode());
    }

    public function testModuleThatNamesAnOperationOfTheKernelStopsTheBoot(): void
    {
        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('listPlugins');

        Api::bootProject(FixtureProject::create()->withModule(KernelOperationModule::class));
    }

    public function testModuleThatNamesAnOperationThatTheContractDoesNotHaveStopsTheBoot(): void
    {
        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('getUnicorn');

        Api::bootProject(FixtureProject::create()->withModule(UnknownOperationModule::class));
    }

    public function testOperationThatTwoModulesNameStopsTheBoot(): void
    {
        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('another module implements the operation "getProduct"');

        $project = FixtureProject::create()
            ->withModule(ProductModule::class)
            ->withModule(SecondProductModule::class, 'oxid-nova/domain-second');
        Api::bootProject($project);
    }

    /**
     * Without the check each request of the operation gets the answer 501, as if no module had it.
     */
    public function testServiceThatIsNotAnAdapterStopsTheBoot(): void
    {
        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('"wrong.adapter"');

        Api::bootProject(FixtureProject::create()->withModule(WrongAdapterModule::class));
    }

    public function testServiceThatTheModuleDoesNotRegisterStopsTheBoot(): void
    {
        $this->expectException(ModuleNotLoadable::class);
        $this->expectExceptionMessage('"missing.adapter"');

        Api::bootProject(FixtureProject::create()->withModule(MissingAdapterModule::class));
    }

    private static function get(string $path): Response
    {
        $api = Api::bootProject(FixtureProject::create()->withModule(ProductModule::class));
        $certificate = $api->client('reader', 'catalog:read');

        return $api->send('GET', $path, $certificate, $api->token('reader', $certificate));
    }
}
