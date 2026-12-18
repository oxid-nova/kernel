<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use Doctrine\DBAL\Connection;
use OxidNova\Kernel\Database\OldRows;
use OxidNova\Kernel\Delivery\Claims;
use OxidNova\Kernel\Delivery\Cleanup;
use OxidNova\Kernel\Delivery\DeliveryClientFactory;
use OxidNova\Kernel\Delivery\DeliveryQueue;
use OxidNova\Kernel\Delivery\Dispatcher;
use OxidNova\Kernel\Delivery\FanOut;
use OxidNova\Kernel\Delivery\NextEvents;
use OxidNova\Kernel\Event\BrokerBus;
use OxidNova\Kernel\Event\BrokerFactory;
use OxidNova\Kernel\Event\Bus;
use OxidNova\Kernel\Event\EventSerializer;
use OxidNova\Kernel\Event\MessengerBus;
use OxidNova\Kernel\Event\Transport;
use OxidNova\Kernel\Maintenance\Retention;
use OxidNova\Kernel\Secret\SecretBox;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The parts of the delivery worker, built by hand on the test database. A test runs one step of the
 * worker at a time, and lets time pass with a change of the database.
 */
final readonly class Workbench
{
    private function __construct(private Connection $connection)
    {
    }

    public static function open(): self
    {
        return new self(TestDatabase::connect());
    }

    public static function secretBox(): SecretBox
    {
        $key = $_ENV[Environment::SECRET_KEY] ?? null;

        return new SecretBox(is_string($key) ? $key : throw new RuntimeException('The tests have no secret key.'));
    }

    /**
     * The bus of the transport that MESSENGER_TRANSPORT_DSN selects for the test.
     */
    public function bus(): Bus
    {
        $dsn = $_ENV[Environment::TRANSPORT] ?? null;
        $dsn = is_string($dsn) ? $dsn : throw new RuntimeException('The tests have no transport.');
        $table = new MessengerBus($this->connection, TestDatabase::url(), new NullLogger());
        $factory = new BrokerFactory(new EventSerializer());
        $broker = new BrokerBus($this->connection, $table, $factory, $dsn, new NullLogger());

        return Transport::ofDsn($dsn)->bus($table, $broker);
    }

    /**
     * One step of the worker on the bus: each waiting event is queued for its subscribers.
     *
     * @return int the number of events that the step read
     */
    public function fanOut(): int
    {
        return $this->fanOutOf($this->bus())->run();
    }

    public function fanOutAll(): void
    {
        $fanOut = $this->fanOutOf($this->bus());
        while ($fanOut->run() > 0) {
            continue;
        }
    }

    public function fanOutOf(Bus $bus): FanOut
    {
        return new FanOut($bus, $this->queue(), $this->connection, TestDatabase::url());
    }

    public function queue(): DeliveryQueue
    {
        return new DeliveryQueue($this->connection);
    }

    public function dispatcher(?HttpClientInterface $client = null): Dispatcher
    {
        $client ??= (new DeliveryClientFactory())->create(null, null, null, true);

        $claims = new Claims($this->connection, new NextEvents($this->connection));

        return new Dispatcher($claims, $client, self::secretBox(), new NullLogger());
    }

    public function retention(): Retention
    {
        return new Retention(new OldRows($this->connection));
    }

    public function cleanup(): Cleanup
    {
        return new Cleanup(new OldRows($this->connection), new NullLogger());
    }

    /**
     * Sends until no request is in flight and no event is due.
     */
    public function deliverAll(Dispatcher $dispatcher): void
    {
        do {
            $work = $dispatcher->tick();
            $dispatcher->drain();
        } while ($work > 0);
    }

    /**
     * Time passes: each waiting event is due now, and no worker holds one.
     */
    public static function letTheDelaysPass(): void
    {
        $past = "'2000-01-01 00:00:00'";
        TestDatabase::execute('UPDATE kernel_deliveries SET available_at = ' . $past . ', claimed_until = NULL');
    }

    /**
     * @return list<array<string, string|int|null>> the delivery rows, oldest first
     */
    public static function deliveries(string $condition = '1 = 1'): array
    {
        $columns = 'id, plugin_id, event_id, body, state, attempts, on_disabled, claimed_until';

        $sql = 'SELECT ' . $columns . ' FROM kernel_deliveries WHERE ' . $condition . ' ORDER BY id';

        return TestDatabase::rows($sql);
    }
}
