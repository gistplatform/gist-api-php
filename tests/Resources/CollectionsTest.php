<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CollectionsTest extends TestCase
{
    public function testRES_034_collections_list_requests_query_params_and_returns_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'collections' => [['id' => 1, 'slug_id' => 'getting-started']],
            'page' => (object) [],
        ]);

        $page = $client->collections->list(['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'slug_id' => 'getting-started']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/collections?page=2&per_page=10',
            null,
        );
    }

    public function testRES_035_collections_find_fetches_by_slug_id_and_unwraps_collection(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['collection' => ['id' => 1, 'slug_id' => 'getting-started']]);

        $result = $client->collections->find('getting-started');

        self::assertSame(['id' => 1, 'slug_id' => 'getting-started'], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/collections/getting-started',
            null,
        );
    }

    public function testRES_036_collections_find_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->collections->find(null), 'id is required');
        $this->assertInvalidArgument(fn () => $client->collections->find('.'), 'id is invalid');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_037_collections_create_posts_keyword_attributes_and_unwraps_collection(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['collection' => ['id' => 1, 'name' => 'Getting started']]);

        $result = $client->collections->create(translations: ['en' => ['name' => 'Getting started']]);

        self::assertSame(['id' => 1, 'name' => 'Getting started'], $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/collections',
            '{"translations":{"en":{"name":"Getting started"}}}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_038_collections_create_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->collections->create(translations: ['en' => ['name' => 'Getting started']]);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
            self::assertSame(200, $error->status);
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_039_collections_update_patches_keyword_attributes_and_unwraps_collection(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['collection' => ['id' => 1, 'name' => 'Updated']]);

        $result = $client->collections->update('getting-started', name: 'Updated');

        self::assertSame(['id' => 1, 'name' => 'Updated'], $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/getting-started',
            '{"name":"Updated"}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_040_collections_update_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->collections->update(null, name: 'Updated'),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->collections->update('.', name: 'Updated'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_041_collections_update_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->collections->update('getting-started', name: 'Updated');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_042_collections_delete_deletes_collection_and_returns_whole_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['message' => 'Collection deleted successfully.']);

        $result = $client->collections->delete('getting-started');

        self::assertSame(['message' => 'Collection deleted successfully.'], $result);
        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/collections/getting-started',
            null,
        );
    }

    public function testRES_043_collections_delete_rejects_null_and_dot_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->collections->delete(null), 'id is required');
        $this->assertInvalidArgument(fn () => $client->collections->delete('.'), 'id is invalid');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_044_collections_delete_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->collections->delete('getting-started');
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
