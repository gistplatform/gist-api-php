<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

use Gist\Api\ApiError;
use Gist\Api\Client;
use Gist\Api\ConnectionError;
use Gist\Api\GistError;
use Gist\Api\RateLimitError;
use InvalidArgumentException;

final class Transport
{
    public const USER_AGENT = 'gist-api-php/1.0.0';

    public readonly string $baseUrl;

    /** @var \Closure(): string */
    private readonly \Closure $authorization;

    private readonly float $openTimeout;

    private readonly float $readTimeout;

    private readonly int $maxRetries;

    private readonly HttpClient $http;

    /** @var \Closure(float): void */
    private readonly \Closure $pause;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /** @var \Closure(float, float): float */
    private readonly \Closure $uniform;

    /**
     * @param (callable(float): void)|null $pause
     * @param (callable(): float)|null $clock
     * @param (callable(float, float): float)|null $uniform
     */
    public function __construct(
        #[\SensitiveParameter] mixed $accessToken,
        mixed $baseUrl = Client::DEFAULT_BASE_URL,
        mixed $openTimeout = 5.0,
        mixed $readTimeout = 30.0,
        mixed $maxRetries = 2,
        ?HttpClient $http = null,
        ?callable $pause = null,
        ?callable $clock = null,
        ?callable $uniform = null,
    ) {
        // var_export bypasses __debugInfo and includes private property values.
        $token = Validation::normalizeToken($accessToken);
        $this->authorization = static fn (): string => 'Bearer ' . $token;
        $this->baseUrl = Validation::normalizeBaseUrl($baseUrl);
        $this->openTimeout = Validation::validateTimeout('open_timeout', $openTimeout);
        $this->readTimeout = Validation::validateTimeout('read_timeout', $readTimeout);
        $this->maxRetries = Validation::validateMaxRetries($maxRetries);
        $this->http = $http ?? new CurlHttpClient();
        $this->pause = $pause !== null
            ? \Closure::fromCallable($pause)
            : static function (float $seconds): void {
                if ($seconds > 0.0) {
                    usleep((int) round($seconds * 1_000_000.0));
                }
            };
        $this->clock = $clock !== null
            ? \Closure::fromCallable($clock)
            : static fn (): float => microtime(true);
        $this->uniform = $uniform !== null
            ? \Closure::fromCallable($uniform)
            : static fn (float $min, float $max): float => $min
                + (mt_rand() / (float) mt_getrandmax()) * ($max - $min);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public function request(
        string $method,
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $expect = null,
    ): mixed {
        return Response::plain($this->requestRaw($method, $path, $query, $body, $expect));
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public function requestRaw(
        string $method,
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $expect = null,
        ?string $rawBody = null,
        ?string $contentType = null,
    ): mixed {
        $normalizedMethod = $this->normalizeMethod($method);
        $request = $this->buildRequest(
            $normalizedMethod,
            $path,
            $query,
            $body,
            $rawBody,
            $contentType,
        );
        $attempt = 0;
        while (true) {
            try {
                $response = $this->http->send($request);
                $status = $response->status;
                $headers = self::normalizeResponseHeaders($response->headers);
                $text = Utf8::scrub($response->body);
                if ($status < 200 || $status > 299) {
                    throw ApiError::fromResponse($status, $headers, $text);
                }
                if (trim($text) === '') {
                    return null;
                }
                try {
                    $raw = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw new ApiError(
                        'Invalid JSON in response (HTTP ' . $status . ')',
                        $status,
                        $headers,
                        $text,
                    );
                }
                if (Response::isErrorBody($raw, $expect)) {
                    throw ApiError::fromErrorBody($status, $headers, $text);
                }

                return $raw;
            } catch (TransportFailure $failure) {
                if ($this->shouldRetryTransport($normalizedMethod, $failure) && $attempt < $this->maxRetries) {
                    $this->pause($this->backoffDelay($attempt));
                    $attempt++;
                    continue;
                }
                throw $this->connectionError($failure);
            } catch (ApiError $error) {
                if ($this->shouldRetryApi($normalizedMethod, $error) && $attempt < $this->maxRetries) {
                    $this->pause($this->apiRetryDelay($error, $attempt));
                    $attempt++;
                    continue;
                }
                throw $error;
            }
        }
    }

    public function followLinkRaw(
        string $link,
        string $method = 'GET',
        mixed $body = null,
        ?string $expect = null,
    ): mixed {
        $path = $this->resolveLink($link);

        return $this->requestRaw($method, $path, null, $body, $expect);
    }

    public function followLink(
        string $link,
        string $method = 'GET',
        mixed $body = null,
        ?string $expect = null,
    ): mixed {
        return Response::plain($this->followLinkRaw($link, $method, $body, $expect));
    }

    public function getLink(string $url, ?string $expect = null): mixed
    {
        return $this->followLink($url, 'GET', null, $expect);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['base_url' => $this->baseUrl];
    }

    public function __toString(): string
    {
        return sprintf('#<%s base_url="%s">', self::class, $this->baseUrl);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    private function buildRequest(
        string $method,
        string $path,
        ?array $query,
        mixed $body,
        ?string $rawBody,
        ?string $contentType,
    ): HttpRequest {
        if ($path === '') {
            $path = '/';
        } elseif (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        $pathWithQuery = Validation::appendQuery($path, $query);

        $bytes = null;
        $contentTypeHeader = null;
        if ($rawBody !== null) {
            if ($body !== null) {
                throw new InvalidArgumentException('body must be null when rawBody is given');
            }
            if ($contentType !== null && preg_match('/[\r\n]/', $contentType) === 1) {
                throw new InvalidArgumentException('content_type contains invalid characters');
            }
            $bytes = $rawBody;
            $contentTypeHeader = $contentType;
        } elseif ($contentType !== null) {
            throw new InvalidArgumentException('contentType requires rawBody');
        } elseif ($body !== null) {
            $payload = is_array($body) ? (object) $body : $body;
            try {
                $encoded = json_encode(
                    $payload,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );
            } catch (\JsonException $exception) {
                throw new InvalidArgumentException('body is not JSON serializable', 0, $exception);
            }
            $bytes = $encoded;
            $contentTypeHeader = 'application/json';
        }

        $headers = [
            'Authorization' => ($this->authorization)(),
            'Accept' => 'application/json',
            'User-Agent' => self::USER_AGENT . ' php/' . PHP_VERSION,
        ];
        if ($bytes !== null) {
            if ($contentTypeHeader !== null) {
                $headers['Content-Type'] = $contentTypeHeader;
            }
            $headers['Content-Length'] = (string) strlen($bytes);
        }

        return new HttpRequest(
            method: $method,
            url: $this->baseUrl . $pathWithQuery,
            headers: $headers,
            body: $bytes,
            openTimeout: $this->openTimeout,
            readTimeout: $this->readTimeout,
        );
    }

    private function normalizeMethod(string $method): string
    {
        $normalized = strtoupper($method);
        if (!in_array($normalized, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('unsupported HTTP method: ' . $method);
        }

        return $normalized;
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<string, mixed>
     */
    private static function normalizeResponseHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $key => $value) {
            $normalized[strtolower((string) $key)] = $value;
        }

        return $normalized;
    }

    private function shouldRetryApi(string $method, ApiError $error): bool
    {
        if ($error->status === 429) {
            return true;
        }

        return $method === 'GET' && in_array($error->status, [502, 503, 504], true);
    }

    private function shouldRetryTransport(string $method, TransportFailure $failure): bool
    {
        if ($failure->phase === 'connect') {
            return $failure->kind !== 'tls';
        }
        if ($failure->phase === 'request') {
            return $method === 'GET';
        }

        return false;
    }

    private function apiRetryDelay(ApiError $error, int $attempt): float
    {
        if ($error->status === 429) {
            $fallback = min((float) (2 ** $attempt), 10.0);
            if ($error instanceof RateLimitError && $error->resetAt !== null) {
                $delay = $error->resetAt->getTimestamp() - ($this->clock)();
                if ($delay > 0.0) {
                    return min($delay, 10.0);
                }
            }

            return $fallback;
        }

        return $this->backoffDelay($attempt);
    }

    private function backoffDelay(int $attempt): float
    {
        $base = min(0.5 * (2 ** $attempt), 10.0);
        $jitter = ($this->uniform)(0.0, 0.25);

        return min((float) $base * (1.0 + $jitter), 10.0);
    }

    private function pause(float $seconds): void
    {
        ($this->pause)($seconds);
    }

    private function connectionError(TransportFailure $failure): ConnectionError
    {
        $cause = $failure->cause;
        $message = match ($failure->kind) {
            'read_timeout' => 'read timeout: ' . $cause->getMessage(),
            'tls' => 'TLS error: ' . $cause->getMessage(),
            'host_unreachable' => 'host unreachable error: ' . $cause->getMessage(),
            default => get_class($cause) . ': ' . $cause->getMessage(),
        };

        return new ConnectionError($message, $cause);
    }

    private function resolveLink(string $link): string
    {
        if (
            $link === ''
            || preg_match('//u', $link) !== 1
            || preg_match('/[\s\x00-\x1F\x7F]/u', $link) === 1
            || str_contains($link, '\\')
            || preg_match('/%(?![0-9A-Fa-f]{2})/', $link) === 1
        ) {
            throw new GistError('Invalid pagination link');
        }

        $rest = $link;
        $hasAuthority = false;
        if (preg_match('~^([A-Za-z][A-Za-z0-9+.-]*):~', $rest, $matches) === 1) {
            $scheme = strtolower($matches[1]);
            if (!in_array($scheme, ['http', 'https'], true)) {
                throw new GistError('Invalid pagination link');
            }
            $rest = substr($rest, strlen($matches[0]));
            if (!str_starts_with($rest, '//')) {
                throw new GistError('Invalid pagination link');
            }
            $hasAuthority = true;
            $rest = substr($rest, 2);
        } elseif (str_starts_with($rest, '//')) {
            $hasAuthority = true;
            $rest = substr($rest, 2);
        }

        if ($hasAuthority) {
            $authorityLength = strcspn($rest, '/?#');
            $authority = substr($rest, 0, $authorityLength);
            $rest = substr($rest, $authorityLength);
            $this->validateLinkAuthority($authority);
        }

        $fragmentPosition = strpos($rest, '#');
        if ($fragmentPosition !== false) {
            $rest = substr($rest, 0, $fragmentPosition);
        }
        $queryPosition = strpos($rest, '?');
        if ($queryPosition !== false) {
            $path = substr($rest, 0, $queryPosition);
            $query = substr($rest, $queryPosition + 1);
        } else {
            $path = $rest;
            $query = '';
        }

        $basePath = parse_url($this->baseUrl, PHP_URL_PATH);
        $basePath = is_string($basePath) ? rtrim($basePath, '/') : '';
        if ($basePath !== '') {
            if ($path === $basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $basePath . '/')) {
                $path = substr($path, strlen($basePath));
            }
        }
        if ($path === '' || !str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        if ($query !== '') {
            $path .= '?' . $query;
        }

        return $path;
    }

    private function validateLinkAuthority(string $authority): void
    {
        if ($authority === '') {
            throw new GistError('Invalid pagination link');
        }
        $atPosition = strrpos($authority, '@');
        if ($atPosition !== false) {
            $authority = substr($authority, $atPosition + 1);
        }
        if ($authority === '') {
            throw new GistError('Invalid pagination link');
        }

        if ($authority[0] === '[') {
            $closing = strpos($authority, ']');
            if ($closing === false || $closing <= 1) {
                throw new GistError('Invalid pagination link');
            }
            $remainder = substr($authority, $closing + 1);
            if ($remainder === '') {
                return;
            }
            if ($remainder[0] !== ':') {
                throw new GistError('Invalid pagination link');
            }
            $this->validateLinkPort(substr($remainder, 1));

            return;
        }

        if (substr_count($authority, ':') > 1) {
            throw new GistError('Invalid pagination link');
        }
        if (str_contains($authority, ':')) {
            [$host, $port] = explode(':', $authority, 2);
            if ($host === '') {
                throw new GistError('Invalid pagination link');
            }
            $this->validateLinkPort($port);

            return;
        }
    }

    private function validateLinkPort(string $port): void
    {
        if ($port === '' || preg_match('/^[0-9]+$/D', $port) !== 1) {
            throw new GistError('Invalid pagination link');
        }
        $number = (int) $port;
        if ($number < 1 || $number > 65535) {
            throw new GistError('Invalid pagination link');
        }
    }
}
