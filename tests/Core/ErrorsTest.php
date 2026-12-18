<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use DateTimeImmutable;
use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\BadRequestError;
use Gist\Api\ConnectionError;
use Gist\Api\GistError;
use Gist\Api\NotFoundError;
use Gist\Api\PermissionError;
use Gist\Api\RateLimitError;
use Gist\Api\ServerError;
use Gist\Api\UnprocessableEntityError;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ErrorsTest extends TestCase
{
    public function testCORE_041_error_classes_form_expected_hierarchy(): void
    {
        self::assertTrue(is_subclass_of(GistError::class, \Exception::class));
        self::assertTrue(is_subclass_of(ConnectionError::class, GistError::class));

        self::assertTrue(is_subclass_of(ApiError::class, GistError::class));

        foreach ([
            BadRequestError::class,
            AuthenticationError::class,
            PermissionError::class,
            NotFoundError::class,
            UnprocessableEntityError::class,
            RateLimitError::class,
            ServerError::class,
        ] as $class) {
            self::assertTrue(is_subclass_of($class, GistError::class), $class);
            self::assertTrue(is_subclass_of($class, ApiError::class), $class);
        }

        $cause = new RuntimeException('socket closed');
        $connection = new ConnectionError('Connection reset', $cause);
        self::assertSame($cause, $connection->getPrevious());
        self::assertSame($cause, $connection->cause);
        self::assertSame('Connection reset', $connection->getMessage());
    }

    public function testCORE_042_status_mapping_selects_documented_error_subclasses(): void
    {
        $mappings = [
            400 => BadRequestError::class,
            401 => AuthenticationError::class,
            403 => PermissionError::class,
            404 => NotFoundError::class,
            422 => UnprocessableEntityError::class,
            429 => RateLimitError::class,
            500 => ServerError::class,
            502 => ServerError::class,
            503 => ServerError::class,
        ];

        foreach ($mappings as $status => $class) {
            $error = ApiError::fromResponse($status, [], '');
            self::assertSame($class, $error::class, (string) $status);
            self::assertInstanceOf(ApiError::class, $error);
            self::assertSame($status, $error->status);
        }
    }

    public function testCORE_043_other_non_2xx_status_returns_plain_api_error(): void
    {
        $error = ApiError::fromResponse(409, [], '');

        self::assertSame(ApiError::class, $error::class);
        self::assertSame(409, $error->status);
    }

    public function testCORE_044_error_parser_extracts_errors_code_message_and_lowercase_headers(): void
    {
        $body = json_encode([
            'errors' => [[
                'code' => 'validation_error',
                'message' => 'Email is invalid',
                'field' => 'email',
                'value' => 'bad',
            ]],
        ], JSON_THROW_ON_ERROR);
        $headers = ['X-Request-Id' => 'req-123'];

        $error = ApiError::fromResponse(400, $headers, $body);

        self::assertInstanceOf(BadRequestError::class, $error);
        self::assertSame(400, $error->status);
        self::assertSame(['x-request-id' => 'req-123'], $error->headers);
        self::assertSame($body, $error->body);
        self::assertSame('validation_error', $error->apiCode);
        self::assertSame('Email is invalid', $error->getMessage());
        self::assertSame([[
            'code' => 'validation_error',
            'message' => 'Email is invalid',
            'field' => 'email',
            'value' => 'bad',
        ]], $error->errors);
    }

    public function testCORE_045_429_message_body_uses_message_field(): void
    {
        $body = json_encode(['message' => 'Too many requests. Retry later.'], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(429, [], $body);

        self::assertInstanceOf(RateLimitError::class, $error);
        self::assertSame('Too many requests. Retry later.', $error->getMessage());
        self::assertSame([], $error->errors);
        self::assertNull($error->apiCode);
    }

    public function testCORE_046_500_error_body_uses_error_field(): void
    {
        $body = json_encode(['error' => 'Something went wrong'], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(500, [], $body);

        self::assertInstanceOf(ServerError::class, $error);
        self::assertSame('Something went wrong', $error->getMessage());
        self::assertSame([], $error->errors);
    }

    public function testCORE_047_503_string_errors_field_becomes_message(): void
    {
        $body = json_encode([
            'status' => 'error',
            'errors' => 'Service temporarily unavailable',
        ], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(503, [], $body);

        self::assertInstanceOf(ServerError::class, $error);
        self::assertSame('Service temporarily unavailable', $error->getMessage());
        self::assertSame([], $error->errors);
    }

    public function testCORE_048_empty_error_body_falls_back_to_http_status_and_keeps_raw_body(): void
    {
        $error = ApiError::fromResponse(401, [], '');

        self::assertInstanceOf(AuthenticationError::class, $error);
        self::assertSame('HTTP 401', $error->getMessage());
        self::assertSame([], $error->errors);
        self::assertNull($error->apiCode);
        self::assertSame('', $error->body);
    }

    public function testCORE_049_non_json_error_body_falls_back_to_http_status_and_keeps_raw_body(): void
    {
        $html = '<html><body>Bad gateway</body></html>';

        $error = ApiError::fromResponse(502, [], $html);

        self::assertInstanceOf(ServerError::class, $error);
        self::assertSame('HTTP 502', $error->getMessage());
        self::assertSame([], $error->errors);
        self::assertSame($html, $error->body);
    }

    public function testCORE_050_parsed_json_without_usable_message_falls_back_to_http_status(): void
    {
        $body = json_encode(['errors' => [['code' => 'bad', 'message' => '']]], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(422, [], $body);

        self::assertInstanceOf(UnprocessableEntityError::class, $error);
        self::assertSame('HTTP 422', $error->getMessage());
        self::assertSame('bad', $error->apiCode);
        self::assertSame([['code' => 'bad', 'message' => '']], $error->errors);
    }

    public function testCORE_051_invalid_utf8_in_error_message_body_is_scrubbed(): void
    {
        $body = "{\"message\":\"\xff\xfe\"}";

        $error = ApiError::fromResponse(400, [], $body);

        self::assertInstanceOf(BadRequestError::class, $error);
        self::assertSame(1, preg_match('//u', $error->getMessage()));
    }

    public function testCORE_052_invalid_utf8_in_binary_error_body_is_scrubbed(): void
    {
        $body = "{\"errors\":[{\"code\":\"x\",\"message\":\"bad \xff\"}]}";

        $error = ApiError::fromResponse(422, [], $body);

        self::assertInstanceOf(UnprocessableEntityError::class, $error);
        self::assertSame(1, preg_match('//u', $error->getMessage()));
        self::assertArrayHasKey(0, $error->errors);
        self::assertIsString($error->errors[0]['message'] ?? null);
        self::assertSame(1, preg_match('//u', (string) $error->errors[0]['message']));
    }

    public function testCORE_053_invalid_utf8_in_string_errors_field_is_scrubbed(): void
    {
        $body = "{\"errors\":\"\xff \"}";

        $error = ApiError::fromResponse(503, [], $body);

        self::assertInstanceOf(ServerError::class, $error);
        self::assertSame(1, preg_match('//u', $error->getMessage()));
    }

    public function testCORE_054_errors_keeps_only_object_entries_and_reads_first_code_and_message(): void
    {
        $body = json_encode([
            'errors' => [null, 5, ['code' => 'x', 'message' => 'Bad input']],
        ], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(400, [], $body);

        self::assertSame([['code' => 'x', 'message' => 'Bad input']], $error->errors);
        self::assertSame('x', $error->apiCode);
        self::assertSame('Bad input', $error->getMessage());
    }

    public function testCORE_055_direct_api_error_construction_stores_only_object_errors_entries(): void
    {
        $error = new ApiError('failed', errors: [null, 5, ['code' => 'x']]);

        self::assertSame([['code' => 'x']], $error->errors);
        self::assertSame('failed', $error->getMessage());
    }

    public function testCORE_056_http_200_error_body_builder_keeps_real_status_and_headers(): void
    {
        $body = json_encode([
            'errors' => ['Failed to create article for en locale.'],
        ], JSON_THROW_ON_ERROR);

        $error = ApiError::fromErrorBody(200, ['X-Id' => '1'], $body);

        self::assertInstanceOf(UnprocessableEntityError::class, $error);
        self::assertSame(200, $error->status);
        self::assertSame('Failed to create article for en locale.', $error->getMessage());
        self::assertSame(['x-id' => '1'], $error->headers);
    }

    public function testCORE_057_http_200_error_body_builder_falls_back_to_generic_message(): void
    {
        $body = json_encode(['errors' => [422, '']], JSON_THROW_ON_ERROR);

        $error = ApiError::fromErrorBody(200, [], $body);

        self::assertInstanceOf(UnprocessableEntityError::class, $error);
        self::assertSame('The API returned errors with HTTP 200', $error->getMessage());
    }

    public function testCORE_058_first_non_empty_string_error_is_message_when_no_object_entries(): void
    {
        $body = json_encode(['errors' => ['', 'Invalid email']], JSON_THROW_ON_ERROR);

        $error = ApiError::fromResponse(422, [], $body);

        self::assertSame('Invalid email', $error->getMessage());
        self::assertSame([], $error->errors);
    }

    public function testCORE_059_rate_limit_error_parses_limit_and_reset_at_from_headers(): void
    {
        $error = ApiError::fromResponse(429, [
            'x-ratelimit-limit' => '100',
            'x-ratelimit-reset' => '1800000000',
        ], '');

        self::assertInstanceOf(RateLimitError::class, $error);
        self::assertSame(100, $error->limit);
        self::assertInstanceOf(DateTimeImmutable::class, $error->resetAt);
        self::assertSame(1800000000, $error->resetAt->getTimestamp());
    }

    public function testCORE_060_rate_limit_error_leaves_limit_and_reset_at_null_for_unparseable_headers(): void
    {
        $error = ApiError::fromResponse(429, [
            'x-ratelimit-limit' => 'nope',
            'x-ratelimit-reset' => 'soon',
        ], '');

        self::assertInstanceOf(RateLimitError::class, $error);
        self::assertNull($error->limit);
        self::assertNull($error->resetAt);
    }
}
