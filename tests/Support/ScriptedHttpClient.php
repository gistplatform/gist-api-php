<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Support;

use Gist\Api\Internal\HttpClient;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\HttpResponse;
use Gist\Api\Internal\TransportFailure;
use RuntimeException;
use Throwable;

final class ScriptedHttpClient implements HttpClient
{
    /** @var list<HttpResponse|Throwable> */
    private array $queue = [];

    /** @var list<HttpRequest> */
    private array $requests = [];

    public function respond(HttpResponse $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function json(int $status, array $data, array $headers = []): self
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $this->respond(new HttpResponse($status, $headers, $body));
    }

    public function raw(int $status, string $body, array $headers = []): self
    {
        return $this->respond(new HttpResponse($status, $headers, $body));
    }

    public function fail(TransportFailure $failure): self
    {
        $this->queue[] = $failure;

        return $this;
    }

    /**
     * @param array<string, string> $headers
     */
    public function failWith(string $phase, string $kind, Throwable $cause, array $headers = []): self
    {
        return $this->fail(new TransportFailure($phase, $kind, $cause));
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new RuntimeException('No scripted HTTP response available');
        }

        $next = array_shift($this->queue);
        if ($next instanceof Throwable) {
            throw $next;
        }

        if (!$next instanceof HttpResponse) {
            throw new RuntimeException('Invalid scripted HTTP response');
        }

        return $next;
    }

    /**
     * @return list<HttpRequest>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    public function requestCount(): int
    {
        return count($this->requests);
    }

    public function lastRequest(): HttpRequest
    {
        if ($this->requests === []) {
            throw new RuntimeException('No requests were sent');
        }

        return $this->requests[count($this->requests) - 1];
    }
}
