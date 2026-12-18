<?php

declare(strict_types=1);

namespace Gist\Api\Smoke;

use Gist\Api\Client;
use RuntimeException;
use Throwable;

final class Runner
{
    /**
     * @param array<string, mixed> $env
     * @param array{
     *     clientFactory?: callable(string): Client,
     *     badClientFactory?: callable(): Client,
     *     unreachableClientFactory?: callable(): Client,
     *     sleep?: callable(int|float): void,
     *     runId?: string,
     *     stdout?: resource,
     *     stderr?: resource
     * } $options
     */
    public static function main(array $env, array $options = []): int
    {
        $stdout = $options['stdout'] ?? STDOUT;
        if (!is_resource($stdout)) {
            $stdout = STDOUT;
        }
        $stderr = $options['stderr'] ?? STDERR;
        if (!is_resource($stderr)) {
            $stderr = STDERR;
        }

        $apiKey = Guard::apiKey($env);
        if ($apiKey === null) {
            self::write($stderr, "usage: GIST_API_KEY=<api key> php scripts/smoke.php\n");
            return 2;
        }

        $clientFactory = $options['clientFactory'] ?? null;
        if (!is_callable($clientFactory)) {
            $clientFactory = static fn (string $key): Client => new Client($key, Guard::BASE_URL);
        }

        try {
            $client = $clientFactory($apiKey);
            if (!$client instanceof Client) {
                throw new RuntimeException('client factory did not return a Client');
            }
        } catch (Throwable) {
            self::write($stderr, "abort: client initialization failed\n");
            return 1;
        }

        $guardError = Guard::verifyWorkspace($client);
        if ($guardError !== null) {
            self::write($stderr, 'abort: ' . $guardError . "\n");
            return 1;
        }

        $runId = $options['runId'] ?? null;
        if (!is_string($runId) || $runId === '') {
            $runId = self::newRunId();
        }
        $sleep = $options['sleep'] ?? null;
        $badClientFactory = $options['badClientFactory'] ?? null;
        $unreachableClientFactory = $options['unreachableClientFactory'] ?? null;

        try {
            $smoke = new Smoke(
                $client,
                runId: $runId,
                sleep: is_callable($sleep) ? $sleep : null,
                badClientFactory: is_callable($badClientFactory) ? $badClientFactory : null,
                unreachableClientFactory: is_callable($unreachableClientFactory) ? $unreachableClientFactory : null,
            );
            $smoke->run();
            self::write($stdout, $smoke->report() . "\n");

            return $smoke->failureCount() === 0 ? 0 : 1;
        } catch (Throwable) {
            self::write($stderr, "abort: smoke failed\n");
            return 1;
        }
    }

    private static function newRunId(): string
    {
        return dechex(hrtime(true)) . bin2hex(random_bytes(4));
    }

    /**
     * @param resource $stream
     */
    private static function write($stream, string $text): void
    {
        fwrite($stream, $text);
    }
}
