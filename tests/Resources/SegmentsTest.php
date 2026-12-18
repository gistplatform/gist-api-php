<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\AuthenticationError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SegmentsTest extends TestCase
{
    public function testRES_257_segments_list_passes_list_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'segments' => [['id' => 1, 'name' => 'Active']],
            'pages' => (object) [],
        ]);

        $page = $client->segments->list(['page' => 2, 'per_page' => 10, 'include_count' => true]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Active']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame(
            'https://api.getgist.com/segments?page=2&per_page=10&include_count=true',
            $request->url,
        );
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_258_segments_find_fetches_with_query_params_and_unwraps_segment_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['segment' => ['id' => 7, 'name' => 'Active']]);

        $result = $client->segments->find(7, ['include_count' => true]);

        self::assertSame(['id' => 7, 'name' => 'Active'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/segments/7?include_count=true', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_259_segments_list_raises_authentication_error_on_401(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(401, ['message' => 'Unauthorized']);

        try {
            $client->segments->list();
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $exception) {
            self::assertSame(401, $exception->status);
            self::assertSame('Unauthorized', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/segments', $http->lastRequest()->url);
    }

    public function testRES_260_segments_find_rejects_null_and_blank_ids_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        foreach ([null, ' '] as $id) {
            try {
                $client->segments->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_segments_list_follows_next_page_link(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'segments' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/segments?page=2'],
        ]);
        $http->json(200, ['segments' => [['id' => 2]], 'pages' => (object) []]);

        $page = $client->segments->list(['page' => 1]);
        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $http->requestCount());
        self::assertSame('https://api.getgist.com/segments?page=2', $http->lastRequest()->url);
    }

    public function testOP_segments_find_rejects_dot_ids_and_retains_false_include_count(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach (['.', '..'] as $id) {
            try {
                $client->segments->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());

        $http->json(200, ['segment' => ['id' => 7]]);
        $client->segments->find(7, ['include_count' => false]);
        self::assertSame('https://api.getgist.com/segments/7?include_count=false', $http->lastRequest()->url);
    }
}
