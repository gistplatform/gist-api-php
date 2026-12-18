<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Support;

use RuntimeException;

final class LoopbackServer
{
    /** @var resource */
    private $process;

    private bool $stopped = false;

    public readonly int $port;

    public readonly string $stateFile;

    public readonly string $stderrFile;

    public readonly string $directory;

    /**
     * @param list<string> $extraArgs
     */
    private function __construct(
        string $mode,
        string $directory,
        array $extraArgs,
    ) {
        $this->directory = $directory;
        $this->stateFile = $directory . '/state.json';
        $this->stderrFile = $directory . '/server.stderr';
        $command = [
            PHP_BINARY,
            __DIR__ . '/loopback_server.php',
            $mode,
            $this->stateFile,
            ...$extraArgs,
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', $this->stderrFile, 'a'],
        ];
        $process = proc_open($command, $descriptors, $pipes, $directory);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start loopback server');
        }
        $this->process = $process;
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 5);
        $line = fgets($pipes[1]);
        fclose($pipes[1]);
        if ($line === false) {
            proc_terminate($process);
            proc_close($process);
            $stderr = is_file($this->stderrFile) ? (string) file_get_contents($this->stderrFile) : '';
            throw new RuntimeException('Loopback server did not report a port: ' . $stderr);
        }
        $port = (int) trim($line);
        if ($port <= 0) {
            proc_terminate($process);
            proc_close($process);
            throw new RuntimeException('Loopback server reported an invalid port');
        }
        $this->port = $port;
    }

    public static function startClose(): self
    {
        return new self('close', self::makeDirectory(), []);
    }

    public static function startStall(): self
    {
        return new self('stall', self::makeDirectory(), []);
    }

    public static function startRedirect(): self
    {
        return new self('redirect', self::makeDirectory(), []);
    }

    public static function startOk(): self
    {
        return new self('ok', self::makeDirectory(), []);
    }

    public static function startTls(string $certificate, string $privateKey): self
    {
        return new self('tls', self::makeDirectory(), [$certificate, $privateKey]);
    }

    public static function startSlowUpload(): self
    {
        return new self('slow_upload', self::makeDirectory(), []);
    }

    public static function startStallUpload(): self
    {
        return new self('stall_upload', self::makeDirectory(), []);
    }

    public function url(string $scheme = 'http'): string
    {
        return sprintf('%s://127.0.0.1:%d', $scheme, $this->port);
    }

    /**
     * @return array{accepts: int, requests: list<string>, paths: list<string>}
     */
    public function state(): array
    {
        if (!is_file($this->stateFile)) {
            return ['accepts' => 0, 'requests' => [], 'paths' => []];
        }
        $contents = file_get_contents($this->stateFile);
        if (!is_string($contents) || $contents === '') {
            return ['accepts' => 0, 'requests' => [], 'paths' => []];
        }
        $decoded = json_decode($contents, true);
        if (!is_array($decoded)) {
            return ['accepts' => 0, 'requests' => [], 'paths' => []];
        }
        $accepts = $decoded['accepts'] ?? 0;
        $requests = $decoded['requests'] ?? [];
        $paths = $decoded['paths'] ?? [];

        return [
            'accepts' => is_int($accepts) ? $accepts : 0,
            'requests' => is_array($requests) ? array_values(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $requests)) : [],
            'paths' => is_array($paths) ? array_values(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $paths)) : [],
        ];
    }

    public function waitFor(callable $predicate, float $timeoutSeconds = 3.0): void
    {
        $deadline = microtime(true) + $timeoutSeconds;
        while (microtime(true) < $deadline) {
            if ($predicate($this->state())) {
                return;
            }
            usleep(10_000);
        }
    }

    public function stop(): void
    {
        if ($this->stopped) {
            return;
        }
        $this->stopped = true;
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        self::removeDirectory($this->directory);
    }

    private static function makeDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/gist-api-php-loopback-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create temporary directory');
        }

        return $directory;
    }

    private static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = scandir($directory);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
