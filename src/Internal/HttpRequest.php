<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

/** @property-read array<string, string> $headers */
final class HttpRequest
{
    /** @var \Closure(): array<string, string> */
    private readonly \Closure $readHeaders;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        #[\SensitiveParameter] array $headers,
        public readonly ?string $body,
        public readonly float $openTimeout,
        public readonly float $readTimeout,
    ) {
        // Exception traces can retain the request. var_export bypasses __debugInfo.
        $this->readHeaders = static fn (): array => $headers;
    }

    /** @return array<string, string> */
    public function __get(string $name): array
    {
        if ($name !== 'headers') {
            throw new \Error('Undefined property: ' . self::class . '::$' . $name);
        }

        return ($this->readHeaders)();
    }

    public function __isset(string $name): bool
    {
        return $name === 'headers';
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $headers = $this->headers;
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'authorization') {
                $headers[$name] = '[redacted]';
            }
        }

        return [
            'method' => $this->method,
            'url' => $this->url,
            'headers' => $headers,
            'body' => $this->body === null ? null : '[redacted]',
        ];
    }
}
