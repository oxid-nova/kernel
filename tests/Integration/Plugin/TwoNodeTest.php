<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Plugin;

use OxidNova\Kernel\Plugin\PluginRegistry;
use OxidNova\Kernel\Plugin\PluginState;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use OxidNova\Kernel\Tests\Support\Workbench;
use PHPUnit\Framework\TestCase;

/**
 * Two platform nodes on one database (section 9.6.4 rule 1). A node keeps no copy of the registry: a change
 * through one node is effective at the next request of each node.
 */
final class TwoNodeTest extends TestCase
{
    public function testTokenIsRefusedAtTheOtherNodeWithItsNextCallAfterDisable(): void
    {
        $nodeA = Api::boot();
        $nodeB = $nodeA->otherNode();
        $operator = Operator::of($nodeA);
        $id = $operator->register();
        $operator->enable($id);
        $certificate = $nodeA->pluginClient('erp', 'acme/erp-connector', 'plugins:read');
        $token = $nodeA->token('erp', $certificate);
        $before = $nodeB->send('GET', '/v1/plugins', $certificate, $token);

        $operator->disable($id);
        $whileDisabled = $nodeB->send('GET', '/v1/plugins', $certificate, $token);
        $operator->at($nodeB)->enable($id);
        $afterEnable = $nodeA->send('GET', '/v1/plugins', $certificate, $token);

        self::assertSame(200, $before->getStatusCode());
        self::assertSame(401, $whileDisabled->getStatusCode());
        self::assertSame(200, $afterEnable->getStatusCode());
    }

    public function testSecondNodeThatMakesTheSameChangeGetsAConflict(): void
    {
        $nodeA = Api::boot();
        $operator = Operator::of($nodeA);
        $id = $operator->register();

        $first = $operator->enable($id);
        $second = $operator->at($nodeA->otherNode())->enable($id);

        self::assertSame([200, 409], [$first->getStatusCode(), $second->getStatusCode()]);
        self::assertSame('enabled', Contract::body($operator->read($id))['state']);
        // The audit log agrees with the final state: one change was made, one was refused.
        self::assertSame(
            [['operation' => 'enablePlugin', 'status' => 200], ['operation' => 'enablePlugin', 'status' => 409]],
            TestDatabase::rows(
                'SELECT operation, status FROM kernel_audit_log'
                . " WHERE plugin_id = '$id' AND operation = 'enablePlugin' ORDER BY id",
            ),
        );
    }

    /**
     * Two nodes read the plugin at the same time and then both write. The write of the node that is late
     * finds a plugin that changed after it read it.
     */
    public function testWriteOfAPluginThatChangedAfterItWasReadIsAConflict(): void
    {
        $id = Operator::of(Api::boot())->register();
        $nodeA = new PluginRegistry(TestDatabase::connect(), Workbench::secretBox());
        $nodeB = new PluginRegistry(TestDatabase::connect(), Workbench::secretBox());
        $readByA = $nodeA->find($id);
        $readByB = $nodeB->find($id);
        self::assertNotNull($readByA);
        self::assertNotNull($readByB);

        $nodeA->changeState($readByA, PluginState::Enabled);

        try {
            $nodeB->changeState($readByB, PluginState::Enabled);
            self::fail('The stale write was accepted.');
        } catch (ApiProblem $problem) {
            self::assertSame(409, $problem->getStatusCode());
        }
        self::assertSame(
            [['state' => 'enabled', 'revision' => 1]],
            TestDatabase::rows('SELECT state, revision FROM kernel_plugins'),
        );
    }

    public function testUninstallOfAPluginThatChangedAfterItWasReadIsAConflictAndRemovesNothing(): void
    {
        $id = Operator::of(Api::boot())->register();
        $nodeA = new PluginRegistry(TestDatabase::connect(), Workbench::secretBox());
        $nodeB = new PluginRegistry(TestDatabase::connect(), Workbench::secretBox());
        $readByB = $nodeB->find($id);
        $readByA = $nodeA->find($id);
        self::assertNotNull($readByA);
        self::assertNotNull($readByB);

        $nodeA->changeState($readByA, PluginState::Enabled);

        try {
            $nodeB->remove($readByB);
            self::fail('The stale uninstall was accepted.');
        } catch (ApiProblem $problem) {
            self::assertSame(409, $problem->getStatusCode());
        }
        self::assertSame([['state' => 'enabled']], TestDatabase::rows('SELECT state FROM kernel_plugins'));
    }
}
