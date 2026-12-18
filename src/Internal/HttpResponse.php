<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

final class HttpResponse
{
    /**
     * @param array<string, mixed> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }
}
