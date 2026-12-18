<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NewsItemsTest extends TestCase
{
    public function testRES_217_news_items_list_requests_items_for_news_center_with_query_params(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'news_items' => [['id' => 11, 'title' => 'Shipping update']],
            'page' => (object) [],
        ]);

        $page = $client->newsItems->list(7, ['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 11, 'title' => 'Shipping update']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/news_centers/7/news_items?page=2&per_page=10',
            null,
        );
    }

    public function testRES_218_news_items_list_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->list(null),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->list('.'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_219_news_items_find_fetches_by_id_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_item' => ['id' => 11, 'title' => 'Shipping update']]);

        $result = $client->newsItems->find(7, 11);

        self::assertSame(['id' => 11, 'title' => 'Shipping update'], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/news_centers/7/news_items/11',
            null,
        );
    }

    public function testRES_220_news_items_find_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(null, 11),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->find('.', 11),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_221_news_items_find_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(7, null),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(7, '.'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_222_news_items_create_posts_keyword_attributes_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['news_item' => ['id' => 11, 'title' => 'Shipping update']]);

        $result = $client->newsItems->create(7, title: 'Shipping update');

        self::assertSame(['id' => 11, 'title' => 'Shipping update'], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/news_centers/7/news_items',
            '{"title":"Shipping update"}',
        );
    }

    public function testRES_223_news_items_create_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->create(null, title: 'Shipping update'),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->create('.', title: 'Shipping update'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_224_news_items_create_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->newsItems->create(7, title: 'Shipping update');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_225_news_items_update_patches_keyword_attributes_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_item' => ['id' => 11, 'title' => 'Updated']]);

        $result = $client->newsItems->update(7, 11, title: 'Updated');

        self::assertSame(['id' => 11, 'title' => 'Updated'], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/news_centers/7/news_items/11',
            '{"title":"Updated"}',
        );
    }

    public function testRES_226_news_items_update_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(null, 11, title: 'Updated'),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->update('.', 11, title: 'Updated'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_227_news_items_update_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(7, null, title: 'Updated'),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(7, '.', title: 'Updated'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_228_news_items_update_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->newsItems->update(7, 11, title: 'Updated');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_229_news_items_delete_deletes_item_and_returns_whole_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['message' => 'News item deleted successfully.']);

        $result = $client->newsItems->delete(7, 11);

        self::assertSame(['message' => 'News item deleted successfully.'], $result);
        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/news_centers/7/news_items/11',
            null,
        );
    }

    public function testRES_230_news_items_delete_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(null, 11),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete('.', 11),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_231_news_items_delete_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(7, null),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(7, '.'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_232_news_items_delete_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->newsItems->delete(7, 11);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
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
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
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
