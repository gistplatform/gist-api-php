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

final class HelpCenterTest extends TestCase
{
    public function testRES_325_help_center_contents_requests_home_items_with_query_params_and_returns_items_list(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/help_center/contents?language=en&page=1&per_page=20';
        $pageMeta = ['first' => $url, 'last' => $url];
        $items = [
            ['type' => 'collection', 'id' => 42, 'name' => 'Guides', 'position' => 1],
            ['type' => 'collection', 'id' => 57, 'name' => 'Help', 'position' => 2],
        ];
        $client->http->json(200, ['items' => $items, 'page' => $pageMeta]);

        $page = $client->helpCenter->contents(['language' => 'en', 'page' => 1, 'per_page' => 20]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame($items, $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            $url,
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_326_help_center_contents_returns_an_empty_list_for_an_empty_home(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['items' => [], 'page' => (object) []]);

        $page = $client->helpCenter->contents();

        self::assertInstanceOf(Page::class, $page);
        self::assertTrue($page->isEmpty());
        self::assertSame([], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/help_center/contents', null);
    }

    public function testRES_327_help_center_update_contents_patches_json_and_returns_the_whole_success_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['success' => true]);

        $result = $client->helpCenter->updateContents(order: ['collection_42', 'collection_57']);

        self::assertSame(['success' => true], $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/help_center/contents',
            '{"order":["collection_42","collection_57"]}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_328_help_center_update_contents_orders_and_removes_home_collections_and_rejects_articles(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['success' => true]);
        $client->http->json(200, ['success' => true]);
        $client->http->json(422, ['message' => 'Only collections can be removed or placed on home']);

        self::assertSame(['success' => true], $client->helpCenter->updateContents(order: ['collection_42', 'collection_57']));
        self::assertSame(['success' => true], $client->helpCenter->updateContents(remove: ['collection_57']));

        try {
            $client->helpCenter->updateContents(order: ['article_7']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('Only collections can be removed or placed on home', $error->getMessage());
        }

        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        $expectedBodies = [
            '{"order":["collection_42","collection_57"]}',
            '{"remove":["collection_57"]}',
            '{"order":["article_7"]}',
        ];
        foreach ($requests as $index => $request) {
            self::assertSame('PATCH', $request->method);
            self::assertSame('https://api.getgist.com/help_center/contents', $request->url);
            self::assertSame($expectedBodies[$index], $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testHelpCenterUpdateContentsRaisesPermissionErrorForReadOnlyKey(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'action_forbidden',
            'message' => 'This API key is read only',
        ]];
        $client->http->json(403, ['errors' => $errors]);

        try {
            $client->helpCenter->updateContents(order: ['collection_42']);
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
            'https://api.getgist.com/help_center/contents',
            '{"order":["collection_42"]}',
        );
    }

    public function testHelpCenterUpdateContentsRaisesFlatUnprocessableMessageForMixedActions(): void
    {
        $client = new TestClient();
        $message = 'Supply one array of order, move or remove and optional position for move only';
        $client->http->json(422, ['message' => $message]);
        $attrs = ['order' => ['collection_42'], 'move' => ['collection_57']];
        $original = $attrs;

        try {
            $client->helpCenter->updateContents($attrs);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame($message, $error->getMessage());
        }

        self::assertSame($original, $attrs);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/help_center/contents',
            '{"order":["collection_42"],"move":["collection_57"]}',
        );
    }

    public function testHelpCenterUpdateContentsRejectsInvalidAttributesBeforeIo(): void
    {
        $client = new TestClient();

        try {
            $client->helpCenter->updateContents('bad');
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }
        try {
            $client->helpCenter->updateContents(['collection_42']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testHelpCenterUpdateContentsDoesNotRetryPatchAfterLostResponse(): void
    {
        $client = new TestClient(maxRetries: 2);
        $cause = new RuntimeException('read timed out');
        $client->http->fail(TransportFailure::readTimeout($cause));

        try {
            $client->helpCenter->updateContents(order: ['collection_42']);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/help_center/contents',
            '{"order":["collection_42"]}',
        );
        self::assertSame([], $client->pauses);
    }

    public function testHelpCenterUpdateContentsRaisesOnHttp200ErrorsWithoutSuccessMarker(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->helpCenter->updateContents(order: ['collection_42']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('x', $error->getMessage());
        }

        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/help_center/contents',
            '{"order":["collection_42"]}',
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
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }

        return $request;
    }
}
