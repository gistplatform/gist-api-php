<?php

declare(strict_types=1);

namespace Gist\Api;

use DateTimeImmutable;

final class RateLimitError extends ApiError
{
    public readonly ?int $limit;

    public readonly ?DateTimeImmutable $resetAt;

    /**
     * @param array<string, mixed> $headers
     * @param array<array-key, mixed> $errors
     */
    public function __construct(
        string $message = '',
        ?int $status = null,
        array $headers = [],
        ?string $body = null,
        array $errors = [],
        mixed $apiCode = null,
    ) {
        parent::__construct($message, $status, $headers, $body, $errors, $apiCode);
        $this->limit = self::parseIntegerHeader($this->headers, 'x-ratelimit-limit');
        $epoch = self::parseIntegerHeader($this->headers, 'x-ratelimit-reset');
        if ($epoch === null) {
            $this->resetAt = null;
        } else {
            try {
                $this->resetAt = new DateTimeImmutable('@' . $epoch);
            } catch (\Exception) {
                $this->resetAt = null;
            }
        }
    }

    /**
     * @param array<string, mixed> $headers
     */
    private static function parseIntegerHeader(array $headers, string $name): ?int
    {
        if (!array_key_exists($name, $headers)) {
            return null;
        }
        $value = $headers[$name];
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || preg_match('/^[+-]?[0-9]+$/D', $text) !== 1) {
            return null;
        }
        $parsed = filter_var($text, FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }
}
