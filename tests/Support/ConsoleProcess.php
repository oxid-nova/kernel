<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use RuntimeException;

/**
 * A console command of the kernel in its own PHP process, as a worker container runs it.
 */
final class ConsoleProcess
{
    private const int SIGTERM = 15;

    /**
     * @param resource $process
     * @param resource $output the standard output of the process
     * @param resource $errors the error output of the process
     */
    private function __construct(
        private readonly mixed $process,
        private readonly mixed $output,
        private readonly mixed $errors,
    ) {
    }

    public static function start(FixtureProject $project, string ...$arguments): self
    {
        $command = [PHP_BINARY, dirname(__DIR__) . '/console.php', ...array_values($arguments)];
        $streams = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $environment = Environment::forProcess() + ['FIXTURE_PROJECT' => $project->root];
        $process = proc_open($command, $streams, $pipes, $project->root, $environment);
        if (!is_resource($process) || !is_resource($pipes[1] ?? null) || !is_resource($pipes[2] ?? null)) {
            throw new RuntimeException('The process did not start.');
        }

        return new self($process, $pipes[1], $pipes[2]);
    }

    public function stop(): int
    {
        proc_terminate($this->process, self::SIGTERM);

        return $this->wait();
    }

    /**
     * @return int the exit code
     */
    public function wait(): int
    {
        do {
            $status = proc_get_status($this->process);
            usleep(20_000);
        } while ($status['running']);

        return $status['exitcode'];
    }

    public function output(): string
    {
        return stream_get_contents($this->output) . stream_get_contents($this->errors);
    }

    /**
     * Waits until the condition holds.
     *
     * @param callable(): bool $condition
     */
    public static function until(callable $condition, float $seconds = 15.0): bool
    {
        $end = microtime(true) + $seconds;
        while (microtime(true) < $end) {
            if ($condition()) {
                return true;
            }
            usleep(100_000);
        }

        return $condition();
    }
}
