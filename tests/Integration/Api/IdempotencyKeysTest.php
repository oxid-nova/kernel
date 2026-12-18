<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Api;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use OxidNova\Kernel\Api\IdempotencyKeys;
use OxidNova\Kernel\Api\StoredResponse;
use OxidNova\Kernel\Problem\ApiProblem;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Two equal requests at the same time have one effect (story H-5; requirements review after sprint 05,
 * R-12). The first request takes the key in its transaction. The second request waits for the end of that
 * transaction: it then gets the first result, or it runs when the first request failed.
 */
final class IdempotencyKeysTest extends TestCase
{
    private Connection $first;
    private Connection $second;
    private string $key;

    protected function setUp(): void
    {
        Api::boot()->client('erp', 'plugins:write');
        $this->first = TestDatabase::connect();
        $this->second = TestDatabase::connect();
        $this->key = bin2hex(random_bytes(12));
        $isMySql = str_starts_with(TestDatabase::url(), 'mysql');
        $this->second->executeStatement(
            $isMySql ? 'SET SESSION innodb_lock_wait_timeout = 1' : "SET lock_timeout = '1s'",
        );
    }

    protected function tearDown(): void
    {
        $this->first->close();
        $this->second->close();
    }

    public function testSecondRequestWaitsWhileTheFirstRequestRuns(): void
    {
        $this->first->beginTransaction();
        $this->second->beginTransaction();
        self::assertNull($this->begin($this->first));

        // The second connection waits for the lock of the key until its lock timeout of one second.
        $this->expectException(DriverException::class);

        $this->begin($this->second);
    }

    public function testSecondRequestGetsTheResultOfTheFirstRequest(): void
    {
        $this->first->beginTransaction();
        self::assertNull($this->begin($this->first));
        $this->complete(new StoredResponse(200, '{"a":1}'));
        $this->first->commit();

        $this->second->beginTransaction();
        $result = $this->begin($this->second);
        $this->second->commit();

        self::assertEquals(new StoredResponse(200, '{"a":1}'), $result);
    }

    public function testSecondRequestRunsWhenTheFirstRequestFailed(): void
    {
        $this->first->beginTransaction();
        self::assertNull($this->begin($this->first));
        $this->first->rollBack();

        $this->second->beginTransaction();
        $result = $this->begin($this->second);
        $this->second->rollBack();

        self::assertNull($result);
    }

    /**
     * The transaction of the second request is not broken by the key that exists: it can still write.
     */
    public function testRequestThatFoundAResultCanStillWriteInItsTransaction(): void
    {
        $this->first->beginTransaction();
        $this->begin($this->first);
        $this->complete(new StoredResponse(204, ''));
        $this->first->commit();

        $this->second->beginTransaction();
        $this->begin($this->second);
        $this->second->insert('kernel_audit_log', [
            'request_id' => bin2hex(random_bytes(16)),
            'status' => 204,
            'occurred_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->second->commit();

        self::assertCount(1, TestDatabase::rows('SELECT id FROM kernel_audit_log WHERE status = 204'));
    }

    public function testSameKeyWithADifferentRequestIsRefused(): void
    {
        $this->first->beginTransaction();
        $this->begin($this->first);
        $this->complete(new StoredResponse(200, '{}'));
        $this->first->commit();

        $this->expectException(ApiProblem::class);

        $this->second->beginTransaction();
        (new IdempotencyKeys($this->second))->begin('erp', 'enablePlugin', $this->key, 'another plugin');
    }

    /**
     * The first request saves its result.
     */
    private function complete(StoredResponse $result): void
    {
        (new IdempotencyKeys($this->first))->complete('erp', 'enablePlugin', $this->key, $result);
    }

    private function begin(Connection $connection): ?StoredResponse
    {
        return (new IdempotencyKeys($connection))->begin('erp', 'enablePlugin', $this->key, 'plugin-1');
    }
}
