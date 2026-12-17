<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;
use LogicException;
use OxidNova\Kernel\Database\Row;
use OxidNova\Kernel\Database\UtcTime;
use stdClass;
use UnexpectedValueException;

/**
 * One event in its envelope (architecture document, section 17.3 rule 4; schema
 * "common/event-envelope.json"). The JSON text of this object is the message of the event bus.
 */
final readonly class RecordedEvent
{
    private const string TYPE = '/^[a-z]+(\.[a-z_]+)+$/';
    private const string TIME = 'Y-m-d\TH:i:s.uP';
    private const string NOT_AN_EVENT = 'The message is not an event of the platform.';

    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        public string $id,
        public string $type,
        public int $version,
        public DateTimeImmutable $occurredAt,
        public string $source,
        public array $payload,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidArgumentException when the type or the version is not one that the envelope permits
     */
    public static function now(string $type, int $version, array $payload, string $source): self
    {
        if (preg_match(self::TYPE, $type) !== 1 || $version < 1) {
            throw new InvalidArgumentException(sprintf('"%s" version %d is no event name.', $type, $version));
        }

        return new self(self::newId(), $type, $version, UtcTime::now(), $source, $payload);
    }

    /**
     * @throws UnexpectedValueException when the text is not an event that this class wrote
     */
    public static function fromJson(string $json): self
    {
        try {
            $event = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            $fields = new Row(is_array($event) ? array_filter($event, is_string(...), ARRAY_FILTER_USE_KEY) : []);
            $occurredAt = DateTimeImmutable::createFromFormat(self::TIME, $fields->string('occurred_at'));
            $payload = is_array($event) ? ($event['payload'] ?? null) : null;
            if ($occurredAt === false || !is_array($payload)) {
                throw new UnexpectedValueException(self::NOT_AN_EVENT);
            }
            $payload = array_filter($payload, is_string(...), ARRAY_FILTER_USE_KEY);

            return new self(
                $fields->string('id'),
                $fields->string('type'),
                $fields->integer('version'),
                $occurredAt,
                $fields->string('source'),
                $payload,
            );
        } catch (JsonException | LogicException) {
            throw new UnexpectedValueException(self::NOT_AN_EVENT);
        }
    }

    public function toJson(): string
    {
        return json_encode([
            'id' => $this->id,
            'type' => $this->type,
            'version' => $this->version,
            'occurred_at' => $this->occurredAt->format(self::TIME),
            'source' => $this->source,
            // An empty PHP array is a JSON list; the payload is an object.
            'payload' => $this->payload === [] ? new stdClass() : $this->payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return string a random UUID (version 4)
     */
    private static function newId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
