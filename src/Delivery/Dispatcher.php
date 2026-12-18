<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Delivery;

use LogicException;
use OxidNova\Kernel\Secret\SecretBox;
use OxidNova\Kernel\Secret\SecretNotReadable;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sends the taken events to the merchant applications (webhook "eventDelivery" of the public contract).
 * The requests of the plugins run at the same time: a merchant application that answers slowly, or not at
 * all, does not delay the events of another plugin.
 *
 * The object keeps the requests that are in flight between two calls. That is the state of a worker
 * process, not data of an API request.
 */
final class Dispatcher
{
    /** Requests that are in flight at the same time: the number of plugins that one worker serves at once. */
    private const int CONCURRENCY = 50;

    /** Seconds that one call waits for an answer before it gives the worker time for its other work. */
    private const float WAIT = 0.05;

    /** @var array<int, ResponseInterface> delivery ID => the request in flight */
    private array $inFlight = [];

    public function __construct(
        private readonly Claims $claims,
        private readonly HttpClientInterface $client,
        private readonly SecretBox $box,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Starts the requests of the events that are due, and saves the results that arrived.
     *
     * @return int the number of requests that this call started or completed; 0 when there was no work
     */
    public function tick(): int
    {
        return $this->start() + $this->collect();
    }

    /**
     * Before the worker stops: waits for the result of each request in flight. A request ends not later
     * than its timeout.
     */
    public function drain(): void
    {
        while ($this->inFlight !== []) {
            $this->collect();
        }
    }

    /**
     * After a failure of the worker: the requests in flight are stopped without a result. Their events
     * are free for a worker when the lease ends.
     */
    public function abandon(): void
    {
        foreach ($this->inFlight as $response) {
            $response->cancel();
        }
        $this->inFlight = [];
    }

    private function start(): int
    {
        $deliveries = $this->claims->claim(self::CONCURRENCY - count($this->inFlight));
        foreach ($deliveries as $delivery) {
            try {
                $this->inFlight[$delivery->id] = $this->client->request('POST', $delivery->url, [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        Signature::HEADER => Signature::sign($delivery->body, $this->box->open($delivery->sealedKey)),
                    ],
                    'body' => $delivery->body,
                    'user_data' => $delivery,
                ]);
            } catch (TransportExceptionInterface) {
                $this->fail($delivery);
            } catch (SecretNotReadable) {
                // The fault of one key, or of the secret key of the installation, is not a fault of the worker.
                $this->logger->error('Event delivery {id}: the signing key cannot be read.', ['id' => $delivery->id]);
                $this->fail($delivery);
            }
        }

        return count($deliveries);
    }

    /**
     * @return int the number of requests that got their result
     */
    private function collect(): int
    {
        $results = 0;
        foreach ($this->client->stream($this->inFlight, self::WAIT) as $response => $chunk) {
            try {
                if ($chunk->isTimeout()) {
                    break;
                }
                // The client throws for a status of 300 or more that the caller did not read at the first chunk.
                $status = $response->getStatusCode();
                if (!$chunk->isLast()) {
                    continue;
                }
                $this->finish($response, $status >= 200 && $status < 300);
            } catch (TransportExceptionInterface) {
                $this->finish($response, false);
            }
            $results++;
        }

        return $results;
    }

    private function finish(ResponseInterface $response, bool $accepted): void
    {
        $delivery = $response->getInfo('user_data');
        if (!$delivery instanceof Delivery) {
            throw new LogicException('A request of the dispatcher carries its delivery.');
        }
        unset($this->inFlight[$delivery->id]);
        if ($accepted) {
            $this->claims->delivered($delivery);

            return;
        }
        $this->fail($delivery);
    }

    private function fail(Delivery $delivery): void
    {
        if ($this->claims->failed($delivery)) {
            $this->logger->error(
                'Event delivery {id}: not accepted after the last retry. The event is dead.',
                ['id' => $delivery->id],
            );
        }
    }
}
