<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use PHPUnit\Framework\TestCase;

/**
 * POST /v1/plugins/{pluginId}/enable and /disable (architecture document, sections 9.6.2 and 9.6.3).
 */
final class EnableDisablePluginTest extends TestCase
{
    public function testInstalledPluginIsEnabled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $response = $operator->enable($id);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('', Contract::responseErrors('enablePlugin', $response));
        self::assertSame('enabled', Contract::body($response)['state']);
        self::assertSame('enabled', Contract::body($operator->read($id))['state']);
    }

    public function testEnabledPluginIsDisabledAndEnabledAgain(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);

        $disabled = $operator->disable($id);
        $enabled = $operator->enable($id);

        self::assertSame(200, $disabled->getStatusCode(), (string) $disabled->getContent());
        self::assertSame('', Contract::responseErrors('disablePlugin', $disabled));
        self::assertSame('disabled', Contract::body($disabled)['state']);
        self::assertSame('enabled', Contract::body($enabled)['state']);
    }

    public function testInstalledPluginCannotBeDisabled(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();

        $response = $operator->disable($id);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('disablePlugin', $response));
        self::assertSame('installed', Contract::body($operator->read($id))['state']);
    }

    public function testEnabledPluginCannotBeEnabledAgain(): void
    {
        $operator = Operator::of(Api::boot());
        $id = $operator->register();
        $operator->enable($id);

        $response = $operator->enable($id);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('', Contract::responseErrors('enablePlugin', $response));
    }

    public function testUnknownPluginIsNotFound(): void
    {
        $operator = Operator::of(Api::boot());

        $enable = $operator->enable('0123456789abcdef0123456789abcdef');
        $disable = $operator->disable('0123456789abcdef0123456789abcdef');

        self::assertSame([404, 404], [$enable->getStatusCode(), $disable->getStatusCode()]);
        self::assertSame('', Contract::responseErrors('enablePlugin', $enable));
        self::assertSame('', Contract::responseErrors('disablePlugin', $disable));
    }

    public function testStateChangeNeedsTheScopeToWriteTheRegistry(): void
    {
        $api = Api::boot();
        $id = Operator::of($api)->register();
        $certificate = $api->client('reader', 'plugins:read');

        $token = $api->token('reader', $certificate);

        $response = $api->send('POST', '/v1/plugins/' . $id . '/enable', $certificate, $token);

        self::assertSame(403, $response->getStatusCode());
    }
}
