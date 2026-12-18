<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Support;

use Gist\Api\Client;
use Gist\Api\Internal\Transport as InternalTransport;

final class TestClient extends Client
{
    public readonly ScriptedHttpClient $http;

    /** @var list<float> */
    public array $pauses = [];

    public float $now = 1_000_000_000.0;

    public float $jitterFraction = 0.0;

    private readonly \Closure $pauseCallback;

    private readonly \Closure $clockCallback;

    private readonly \Closure $uniformCallback;

    public function __construct(
        mixed $accessToken = 'tok',
        mixed $baseUrl = Client::DEFAULT_BASE_URL,
        mixed $openTimeout = 5,
        mixed $readTimeout = 30,
        mixed $maxRetries = 2,
        ?ScriptedHttpClient $http = null,
        ?callable $pause = null,
        ?callable $clock = null,
        ?callable $uniform = null,
    ) {
        $this->http = $http ?? new ScriptedHttpClient();
        $this->pauseCallback = $pause !== null
            ? \Closure::fromCallable($pause)
            : function (float $seconds): void {
                $this->pauses[] = $seconds;
            };
        $this->clockCallback = $clock !== null
            ? \Closure::fromCallable($clock)
            : fn (): float => $this->now;
        $this->uniformCallback = $uniform !== null
            ? \Closure::fromCallable($uniform)
            : fn (float $min, float $max): float => $min + $this->jitterFraction * ($max - $min);

        parent::__construct($accessToken, $baseUrl, $openTimeout, $readTimeout, $maxRetries);
    }

    protected function createTransport(
        string $accessToken,
        string $baseUrl,
        float $openTimeout,
        float $readTimeout,
        int $maxRetries,
    ): InternalTransport {
        return new InternalTransport(
            accessToken: $accessToken,
            baseUrl: $baseUrl,
            openTimeout: $openTimeout,
            readTimeout: $readTimeout,
            maxRetries: $maxRetries,
            http: $this->http,
            pause: $this->pauseCallback,
            clock: $this->clockCallback,
            uniform: $this->uniformCallback,
        );
    }
}
