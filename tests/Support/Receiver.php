<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\Kernel\Database\Row;
use RuntimeException;

/**
 * A merchant application in its own process: the script "receiver.php" on the web server of PHP. It
 * records each request that the platform sends.
 */
final class Receiver
{
    /**
     * @param resource $process
     */
    private function __construct(
        private readonly mixed $process,
        public readonly string $url,
        private readonly string $log,
    ) {
    }

    public static function start(): self
    {
        $port = self::freePort();
        $log = sys_get_temp_dir() . '/oxid-nova-receiver-' . bin2hex(random_bytes(6)) . '.log';
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/receiver.php'];
        $streams = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $environment = ['RECEIVER_LOG' => $log, 'RECEIVER_KEY_FILE' => $log . '.key'];
        $process = proc_open($command, $streams, $pipes, null, $environment);
        if (!is_resource($process)) {
            throw new RuntimeException('The receiver did not start.');
        }
        $receiver = new self($process, 'http://127.0.0.1:' . $port, $log);
        if (!ConsoleProcess::until(static fn (): bool => @fsockopen('127.0.0.1', $port) !== false, 5.0)) {
            throw new RuntimeException('The receiver does not listen.');
        }

        return $receiver;
    }

    /**
     * @return list<array{path: string, signature: string, body: string}> the requests, oldest first
     */
    public function requests(): array
    {
        $requests = [];
        foreach (is_file($this->log) ? (array) file($this->log) : [] as $line) {
            $request = json_decode((string) $line, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($request)) {
                throw new RuntimeException('The receiver log is damaged.');
            }
            $fields = new Row(array_filter($request, is_string(...), ARRAY_FILTER_USE_KEY));
            $requests[] = [
                'path' => $fields->string('path'),
                'signature' => $fields->string('signature'),
                'body' => $fields->string('body'),
            ];
        }

        return $requests;
    }

    /**
     * The merchant gives the signing key of the plugin to the merchant application. The path "/verified"
     * checks each signature with it.
     */
    public function trust(string $signingKey): void
    {
        file_put_contents($this->log . '.key', $signingKey);
    }

    /**
     * @return list<array<string, mixed>> the payload of each event that the receiver got, oldest first
     */
    public function payloads(): array
    {
        return array_map(static fn (array $request): array => Events::payload($request['body']), $this->requests());
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        foreach ([$this->log, $this->log . '.key'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port.');
        }
        $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':') ?: ':0', 1);
        fclose($socket);

        return $port;
    }
}
