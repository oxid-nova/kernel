<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Integration\Event;

use DateTimeImmutable;
use DateTimeZone;
use OxidNova\Kernel\Tests\Support\Api;
use OxidNova\Kernel\Tests\Support\Contract;
use OxidNova\Kernel\Tests\Support\Operator;
use OxidNova\Kernel\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /v1/health shows the queue metrics (architecture document, section 17.1, "Monitoring"). The queue
 * lag is the current time minus "available_at" of the oldest message that is not delivered.
 */
final class QueueMetricsTest extends TestCase
{
    public function testEmptyQueueHasNoLagAndNoRate(): void
    {
        $response = self::health(Api::boot());

        self::assertSame('', Contract::responseErrors('getHealth', $response));
        self::assertSame(
            ['transport' => 'doctrine', 'lag_seconds' => 0, 'rate_per_minute' => 0],
            Contract::body($response)['queue'] ?? null,
        );
    }

    public function testLagIsTheAgeOfTheOldestMessageThatIsNotDelivered(): void
    {
        $api = Api::boot();
        self::message(age: 30, deliveredAt: null);
        self::message(age: 90, deliveredAt: null);

        $queue = self::queue(self::health($api));

        self::assertGreaterThanOrEqual(90, $queue['lag_seconds']);
        self::assertLessThan(95, $queue['lag_seconds']);
        self::assertSame(1, $queue['rate_per_minute'], 'One message is younger than 60 seconds.');
    }

    public function testMessageThatAWorkerTookIsNotInTheLag(): void
    {
        $api = Api::boot();
        self::message(age: 300, deliveredAt: self::time(1));
        self::message(age: 20, deliveredAt: null);

        $queue = self::queue(self::health($api));

        self::assertGreaterThanOrEqual(20, $queue['lag_seconds']);
        self::assertLessThan(25, $queue['lag_seconds']);
    }

    public function testRateIsTheNumberOfEventsOfTheLastMinute(): void
    {
        $api = Api::boot();
        $operator = Operator::of($api);
        $id = $operator->register();
        $operator->enable($id);
        $operator->disable($id);

        $response = self::health($api);

        self::assertSame('', Contract::responseErrors('getHealth', $response));
        self::assertSame(3, self::queue($response)['rate_per_minute']);
        self::assertLessThan(5, self::queue($response)['lag_seconds']);
    }

    public function testRuntimeWithoutTheQueueTableIsUnhealthyAndShowsNoQueue(): void
    {
        $api = Api::boot();
        self::health($api);
        TestDatabase::execute('DROP TABLE kernel_messages');

        $response = self::health($api);

        self::assertSame('unhealthy', Contract::body($response)['status']);
        self::assertArrayNotHasKey('queue', Contract::body($response));
        self::assertSame('', Contract::responseErrors('getHealth', $response));
    }

    /**
     * Performance budget: the health check reads the metrics through an index. With 100,000 events that
     * wait (no worker consumes yet), the request takes not more than 5 ms at the median. A statement that
     * reads each waiting row takes about 20 ms on PostgreSQL (found by the benchmark of the runtime image).
     */
    public function testMetricsOfAQueueWithManyWaitingEventsAreReadThroughAnIndex(): void
    {
        $api = Api::boot();
        self::waitingMessages(100_000);
        self::health($api);
        $durations = [];

        for ($request = 0; $request < 21; $request++) {
            $start = hrtime(true);
            $queue = self::queue(self::health($api));
            $durations[] = (hrtime(true) - $start) / 1_000_000;
        }

        sort($durations);
        self::assertGreaterThan(3000, $queue['lag_seconds']);
        self::assertLessThanOrEqual(5.0, $durations[10], 'Median of the health request in ms.');
    }

    private static function waitingMessages(int $count): void
    {
        $connection = TestDatabase::connect();
        $row = "('{}', '{}', 'events', '%1\$s', '%1\$s')";
        for ($batch = 0; $batch < $count / 1000; $batch++) {
            $rows = [];
            for ($message = 0; $message < 1000; $message++) {
                $rows[] = sprintf($row, self::time(7200 - (int) (($batch * 1000 + $message) * 0.036)));
            }
            $connection->executeStatement(
                'INSERT INTO kernel_messages (body, headers, queue_name, created_at, available_at) VALUES '
                . implode(', ', $rows),
            );
        }
        $analyze = str_starts_with(TestDatabase::url(), 'mysql') ? 'ANALYZE TABLE' : 'ANALYZE';
        $connection->executeStatement($analyze . ' kernel_messages');
        $connection->close();
    }

    private static function health(Api $api): Response
    {
        return $api->send('GET', '/v1/health');
    }

    /**
     * @return array{lag_seconds: int, rate_per_minute: int}
     */
    private static function queue(Response $response): array
    {
        $queue = Contract::body($response)['queue'] ?? null;
        self::assertIsArray($queue);
        self::assertIsInt($queue['lag_seconds'] ?? null);
        self::assertIsInt($queue['rate_per_minute'] ?? null);

        return ['lag_seconds' => $queue['lag_seconds'], 'rate_per_minute' => $queue['rate_per_minute']];
    }

    private static function message(int $age, ?string $deliveredAt): void
    {
        $connection = TestDatabase::connect();
        $connection->insert('kernel_messages', [
            'body' => '{}',
            'headers' => '{}',
            'queue_name' => 'events',
            'created_at' => self::time($age),
            'available_at' => self::time($age),
            'delivered_at' => $deliveredAt,
        ]);
        $connection->close();
    }

    private static function time(int $secondsAgo): string
    {
        $time = new DateTimeImmutable('-' . $secondsAgo . ' seconds', new DateTimeZone('UTC'));

        return $time->format('Y-m-d H:i:s');
    }
}
