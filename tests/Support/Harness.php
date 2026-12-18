<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Support;

use Gist\Api\Internal\Transport;

final class Harness
{
    public readonly ScriptedHttpClient $http;

    public readonly Transport $transport;

    /** @var list<float> */
    public array $pauses = [];

    public float $now = 1_000_000_000.0;

    public float $jitterFraction = 0.0;

    public function __construct(
        int $maxRetries = 2,
        float $openTimeout = 5.0,
        float $readTimeout = 30.0,
        string $accessToken = 'tok',
        string $baseUrl = 'https://api.getgist.com',
    ) {
        $this->http = new ScriptedHttpClient();
        $this->transport = new Transport(
            accessToken: $accessToken,
            baseUrl: $baseUrl,
            openTimeout: $openTimeout,
            readTimeout: $readTimeout,
            maxRetries: $maxRetries,
            http: $this->http,
            pause: function (float $seconds): void {
                $this->pauses[] = $seconds;
            },
            clock: fn (): float => $this->now,
            uniform: fn (float $min, float $max): float => $min + $this->jitterFraction * ($max - $min),
        );
    }
}
