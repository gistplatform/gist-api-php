<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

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

    public function testRES_321_collections_contents_requests_contents_with_query_params_and_returns_items_list(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/collections/42/contents?language=en&page=2&per_page=10';
        $pageMeta = ['first' => $url, 'last' => $url];
        $items = [
            [
                'type' => 'article',
                'id' => 7,
                'title' => 'Reset',
                'language' => 'en',
                'status' => 'published',
                'position' => 1,
            ],
            [
                'type' => 'collection',
                'id' => 8,
                'name' => 'Guides',
                'position' => 2,
            ],
        ];
        $client->http->json(200, ['items' => $items, 'page' => $pageMeta]);

        $page = $client->collections->contents('42', ['language' => 'en', 'page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame($items, $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_322_collections_contents_preserves_language_when_following_page_next(): void
    {
        $client = new TestClient();
        $firstUrl = 'https://api.getgist.com/collections/42/contents?language=en&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/collections/42/contents?language=en&page=2&per_page=1';
        $first = [
            'type' => 'article',
            'id' => 7,
            'title' => 'Reset',
            'language' => 'en',
            'status' => 'published',
            'position' => 1,
        ];
        $second = [
            'type' => 'article',
            'id' => 9,
            'title' => 'Billing',
            'language' => 'en',
            'status' => 'draft',
            'position' => 2,
        ];
        $client->http->json(200, ['items' => [$first], 'page' => ['next' => $nextUrl]]);
        $client->http->json(200, ['items' => [$second], 'page' => (object) []]);

        $page = $client->collections->contents('42', ['language' => 'en', 'page' => 1, 'per_page' => 1]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$first], $page->toArray());
        self::assertSame(['next' => $nextUrl], $page->pages);
        self::assertTrue($page->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([$second], $next->toArray());
        self::assertSame([], $next->pages);
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame($firstUrl, $requests[0]->url);
        self::assertNull($requests[0]->body);
        self::assertSame('Bearer tok', $requests[0]->headers['Authorization'] ?? null);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame($nextUrl, $requests[1]->url);
        self::assertNull($requests[1]->body);
        self::assertSame('Bearer tok', $requests[1]->headers['Authorization'] ?? null);
    }

    public function testRES_323_collections_update_contents_patches_json_and_returns_the_whole_success_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['success' => true]);

        $result = $client->collections->updateContents('42', order: ['article_7', 'collection_8']);

        self::assertSame(['success' => true], $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"order":["article_7","collection_8"]}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_324_collections_update_contents_moves_mixed_item_shapes_with_position(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['success' => true]);
        $entries = ['article_7', ['type' => 'collection', 'id' => 8]];
        $original = $entries;

        $result = $client->collections->updateContents('42', move: $entries, position: 1);

        self::assertSame(['success' => true], $result);
        self::assertSame($original, $entries);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"move":["article_7",{"type":"collection","id":8}],"position":1}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testCollectionsUpdateContentsRaisesPermissionErrorForReadOnlyKey(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'action_forbidden',
            'message' => 'This API key is read only',
        ]];
        $client->http->json(403, ['errors' => $errors]);

        try {
            $client->collections->updateContents('42', order: ['article_7']);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"order":["article_7"]}',
        );
    }

    public function testCollectionsUpdateContentsRaisesFlatUnprocessableMessageForInvalidPosition(): void
    {
        $client = new TestClient();
        $client->http->json(422, ['message' => 'Position must be a positive integer']);

        try {
            $client->collections->updateContents('42', move: ['article_7'], position: 0);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('Position must be a positive integer', $error->getMessage());
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"move":["article_7"],"position":0}',
        );
    }

    public function testCollectionsContentsRejectsInvalidCollectionIdsBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true)
                ? 'collection_id is required'
                : 'collection_id is invalid';
            $this->assertInvalidArgument(fn () => $client->collections->contents($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->collections->updateContents($invalid, order: ['article_7']),
                $message,
            );
        }
        try {
            $client->collections->updateContents('42', 'bad');
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testCollectionsUpdateContentsDoesNotRetryPatchAfterLostResponse(): void
    {
        $client = new TestClient(maxRetries: 2);
        $cause = new RuntimeException('read timed out');
        $client->http->fail(TransportFailure::readTimeout($cause));

        try {
            $client->collections->updateContents('42', order: ['article_7']);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"order":["article_7"]}',
        );
        self::assertSame([], $client->pauses);
    }

    public function testCollectionsUpdateContentsRaisesOnHttp200ErrorsWithoutSuccessMarker(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->collections->updateContents('42', order: ['article_7']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('x', $error->getMessage());
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/collections/42/contents',
            '{"order":["article_7"]}',
        );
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
