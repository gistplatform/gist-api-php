<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NewsCentersTest extends TestCase
{
    public function testRES_213_news_centers_list_requests_centers_and_returns_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'news_centers' => [['id' => 1, 'name' => 'Updates']],
            'page' => (object) [],
        ]);

        $page = $client->newsCenters->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Updates']], $page->toArray());
        self::assertFalse($page->hasNextPage());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/news_centers', null);
    }

    public function testRES_214_news_centers_find_fetches_by_id_and_unwraps_news_center(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_center' => ['id' => 1, 'name' => 'Updates']]);

        $result = $client->newsCenters->find(1);

        self::assertSame(['id' => 1, 'name' => 'Updates'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/news_centers/1', null);
    }

    public function testRES_215_news_centers_find_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->newsCenters->find(null), 'id is required');
        $this->assertInvalidArgument(fn () => $client->newsCenters->find('.'), 'id is invalid');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_216_news_centers_find_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->newsCenters->find(1);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
            self::assertSame(200, $error->status);
        }

        self::assertSame(1, $client->http->requestCount());
    }

    private function assertSingleRequest(
        TestClient $client,
        string $method,
        string $url,
        ?string $body,
    ): HttpRequest {
        self::assertSame(1, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame($method, $request->method);
        self::assertSame($url, $request->url);
        self::assertSame($body, $request->body);
        if ($body === null) {
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }

        return $request;
    }

    private function assertInvalidArgument(callable $call, string $message): void
    {
        try {
            $call();
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
        }
    }
}
