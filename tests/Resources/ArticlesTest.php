<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ArticlesTest extends TestCase
{
    public function testRES_001_articles_list_requests_query_params_and_follows_page_next(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'articles' => [['id' => 1, 'slug_id' => 'how-to']],
            'page' => ['next' => 'https://api.getgist.com/articles?page=2'],
        ]);
        $client->http->json(200, [
            'articles' => [['id' => 2, 'slug_id' => 'next-article']],
            'page' => (object) [],
        ]);

        $page = $client->articles->list(['page' => 1, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'slug_id' => 'how-to']], $page->toArray());
        self::assertTrue($page->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2, 'slug_id' => 'next-article']], $next->toArray());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/articles?page=1&per_page=10', $requests[0]->url);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/articles?page=2', $requests[1]->url);
    }

    public function testRES_002_articles_find_fetches_by_slug_id_and_unwraps_envelope(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['article' => ['id' => 1, 'slug_id' => 'how-to']]);

        $result = $client->articles->find('how-to');

        self::assertSame(['id' => 1, 'slug_id' => 'how-to'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/articles/how-to', null);
    }

    public function testRES_003_articles_find_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->articles->find(null), 'id is required');
        $this->assertInvalidArgument(fn () => $client->articles->find('.'), 'id is invalid');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_004_articles_create_posts_keyword_attributes_and_unwraps_article(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['article' => ['id' => 1, 'title' => 'How to']]);

        $result = $client->articles->create(translations: ['en' => ['title' => 'How to']]);

        self::assertSame(['id' => 1, 'title' => 'How to'], $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/articles',
            '{"translations":{"en":{"title":"How to"}}}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_005_articles_create_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->articles->create(translations: ['en' => ['title' => 'How to']]);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
            self::assertSame(200, $error->status);
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_006_articles_update_patches_keyword_attributes_and_unwraps_article(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['article' => ['id' => 1, 'title' => 'Updated']]);

        $result = $client->articles->update('how-to', title: 'Updated');

        self::assertSame(['id' => 1, 'title' => 'Updated'], $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/articles/how-to',
            '{"title":"Updated"}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_007_articles_update_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->articles->update(null, title: 'Updated'),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->articles->update('.', title: 'Updated'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_008_articles_update_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->articles->update('how-to', title: 'Updated');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_009_articles_delete_deletes_article_and_returns_whole_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['message' => 'Article deleted successfully.']);

        $result = $client->articles->delete('how-to');

        self::assertSame(['message' => 'Article deleted successfully.'], $result);
        $this->assertSingleRequest($client, 'DELETE', 'https://api.getgist.com/articles/how-to', null);
    }

    public function testRES_010_articles_delete_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->articles->delete(null), 'id is required');
        $this->assertInvalidArgument(fn () => $client->articles->delete('.'), 'id is invalid');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_011_articles_delete_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->articles->delete('how-to');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_012_articles_search_searches_with_search_text_and_returns_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['articles' => [['id' => 3, 'slug_id' => 'refunds']]]);

        $page = $client->articles->search(['search_text' => 'refund']);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 3, 'slug_id' => 'refunds']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/articles/search?search_text=refund',
            null,
        );
    }

    public function testRES_013_articles_search_allows_search_without_search_text(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['articles' => [['id' => 4, 'slug_id' => 'all']]]);

        $page = $client->articles->search();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 4, 'slug_id' => 'all']], $page->toArray());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/articles/search', null);
    }

    public function testRES_014_articles_settings_fetches_settings_and_unwraps_envelope(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['knowledgebase_setting' => ['enabled' => true]]);

        $result = $client->articles->settings();

        self::assertSame(['enabled' => true], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/articles/settings', null);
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
