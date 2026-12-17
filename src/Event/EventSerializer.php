<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use LogicException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use UnexpectedValueException;

/**
 * The form of an event as a message of Symfony Messenger, the same on each transport: the body is the
 * event as JSON (its envelope), so that a consumer needs no PHP class of the platform.
 */
final readonly class EventSerializer implements SerializerInterface
{
    private const string JSON = 'application/json';

    /**
     * @param array<array-key, mixed> $encodedEnvelope
     */
    public function decode(array $encodedEnvelope): Envelope
    {
        $body = $encodedEnvelope['body'] ?? null;
        try {
            return new Envelope(RecordedEvent::fromJson(is_string($body) ? $body : ''));
        } catch (UnexpectedValueException $failure) {
            throw new MessageDecodingFailedException($failure->getMessage());
        }
    }

    /**
     * @return array{body: string, headers: array<string, string>}
     */
    public function encode(Envelope $envelope): array
    {
        $event = $envelope->getMessage();
        if (!$event instanceof RecordedEvent) {
            throw new LogicException('The event bus carries only events.');
        }
        $headers = ['type' => $event->type, 'version' => (string) $event->version, 'Content-Type' => self::JSON];

        return ['body' => $event->toJson(), 'headers' => $headers];
    }
}
