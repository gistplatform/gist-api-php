<?php

declare(strict_types=1);

namespace Gist\Api;

use Gist\Api\Internal\Response;
use Gist\Api\Internal\Utf8;

class ApiError extends GistError
{
    public readonly ?int $status;

    /** @var array<string, mixed> */
    public readonly array $headers;

    public readonly ?string $body;

    /** @var list<array<string, mixed>> */
    public readonly array $errors;

    public readonly mixed $apiCode;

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
        parent::__construct(Utf8::scrub($message));
        $this->status = $status;
        $this->headers = self::normalizeHeaders($headers);
        $this->body = $body === null ? null : Utf8::scrub($body);
        $filtered = [];
        foreach ($errors as $entry) {
            $converted = $entry instanceof \stdClass ? Response::plain($entry) : $entry;
            if (is_array($converted)) {
                /** @var array<string, mixed> $objectEntry */
                $objectEntry = $converted;
                $filtered[] = $objectEntry;
            }
        }
        $this->errors = $filtered;
        $this->apiCode = is_string($apiCode) ? Utf8::scrub($apiCode) : $apiCode;
    }

    /**
     * @param array<string, mixed> $headers
     */
    public static function fromResponse(int $status, array $headers = [], ?string $body = null): ApiError
    {
        $text = $body === null ? '' : Utf8::scrub($body);
        $data = self::tryDecode($text);
        [$errors, $code, $message] = self::extractErrorDetails($data);
        $message ??= 'HTTP ' . $status;
        $class = self::classForStatus($status);

        return new $class($message, $status, $headers, $text, $errors, $code);
    }

    /**
     * @param array<string, mixed> $headers
     */
    public static function fromErrorBody(int $status, array $headers = [], ?string $body = null): UnprocessableEntityError
    {
        $text = $body === null ? '' : Utf8::scrub($body);
        $data = self::tryDecode($text);
        [$errors, $code, $message] = self::extractErrorDetails($data);
        $message ??= 'The API returned errors with HTTP ' . $status;

        return new UnprocessableEntityError($message, $status, $headers, $text, $errors, $code);
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $key => $value) {
            $normalized[strtolower((string) $key)] = $value;
        }

        return $normalized;
    }

    private static function tryDecode(string $text): mixed
    {
        if (trim($text) === '') {
            return null;
        }

        try {
            return json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: mixed, 2: ?string}
     */
    private static function extractErrorDetails(mixed $data): array
    {
        if (!$data instanceof \stdClass) {
            return [[], null, null];
        }

        $errors = [];
        $code = null;
        $message = null;
        $rawErrors = property_exists($data, 'errors') ? $data->errors : null;
        if (is_array($rawErrors)) {
            foreach ($rawErrors as $entry) {
                if ($entry instanceof \stdClass) {
                    $converted = Response::plain($entry);
                    if (is_array($converted)) {
                        /** @var array<string, mixed> $objectEntry */
                        $objectEntry = $converted;
                        $errors[] = $objectEntry;
                    }
                }
            }

            if ($errors !== []) {
                $first = $errors[0];
                $rawCode = $first['code'] ?? null;
                $code = is_string($rawCode) ? Utf8::scrub($rawCode) : $rawCode;
                $message = self::usableMessage($first['message'] ?? null);
            } else {
                foreach ($rawErrors as $entry) {
                    $message = self::usableMessage($entry);
                    if ($message !== null) {
                        break;
                    }
                }
            }
        } else {
            $message = self::usableMessage($rawErrors);
        }

        if ($message === null) {
            $message = self::usableMessage(property_exists($data, 'message') ? $data->message : null);
        }
        if ($message === null) {
            $message = self::usableMessage(property_exists($data, 'error') ? $data->error : null);
        }

        return [$errors, $code, $message];
    }

    private static function usableMessage(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $scrubbed = Utf8::scrub($value);

        return preg_match('/\S/u', $scrubbed) === 1 ? $scrubbed : null;
    }

    /**
     * @return class-string<ApiError>
     */
    private static function classForStatus(int $status): string
    {
        return match (true) {
            $status === 400 => BadRequestError::class,
            $status === 401 => AuthenticationError::class,
            $status === 403 => PermissionError::class,
            $status === 404 => NotFoundError::class,
            $status === 422 => UnprocessableEntityError::class,
            $status === 429 => RateLimitError::class,
            $status >= 500 && $status <= 599 => ServerError::class,
            default => ApiError::class,
        };
    }
}
