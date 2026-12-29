<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\Roadmap;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RoadmapTest extends TestCase
{
    public function testRES_405_roadmap_list_filters_live_rows_by_board_and_status_and_returns_a_roadmap_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/roadmap?board_id=3&status=planned&page=2&per_page=20';
        $pages = [
            'first' => 'https://api.getgist.com/roadmap?board_id=3&status=planned&page=1&per_page=20',
            'last' => $url,
        ];
        $post = $this->post();
        $client->http->json(200, [
            'roadmap' => [$post],
            'total_count' => 1,
            'pages' => $pages,
        ]);

        $page = $client->roadmap->list([
            'board_id' => 3,
            'status' => 'planned',
            'page' => 2,
            'per_page' => 20,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$post], $page->toArray());
        self::assertSame($pages, $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertFalse(property_exists($page, 'total_count'));
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertStringStartsWith('gist-api-php/1.0.0 php/', $request->headers['User-Agent'] ?? '');
        self::assertStringNotContainsString('/boards', $request->url);
        self::assertStringNotContainsString('/posts', $request->url);
    }

    public function testRES_406_roadmap_list_follows_pages_lazily_validates_filters_allows_read_only_keys_and_retries_get(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $retrying = new TestClient(maxRetries: 2);
        $firstUrl = 'https://api.getgist.com/roadmap?board_id=3&status=planned&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/roadmap?board_id=3&status=planned&page=2&per_page=1';
        $boardFilterUrl = 'https://api.getgist.com/roadmap?board_id=03';
        $statusFilterUrl = 'https://api.getgist.com/roadmap?status=blocked';
        $unknownFilterUrl = 'https://api.getgist.com/roadmap?q=export';
        $readonlyUrl = 'https://api.getgist.com/roadmap?board_id=3';
        $retryUrl = 'https://api.getgist.com/roadmap?page=1';
        $firstPages = ['first' => $firstUrl, 'next' => $nextUrl, 'last' => $nextUrl];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $post = $this->post();
        $secondPost = $this->secondPost();
        $client->http->json(200, [
            'roadmap' => [$post],
            'total_count' => 2,
            'pages' => $firstPages,
        ]);
        $client->http->json(200, [
            'roadmap' => [$secondPost],
            'total_count' => 2,
            'pages' => (object) [],
        ]);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $readonly->http->json(200, [
            'roadmap' => [$post],
            'total_count' => 1,
            'pages' => (object) [],
        ]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->json(200, [
            'roadmap' => [$post],
            'total_count' => 1,
            'pages' => (object) [],
        ]);

        $firstPage = $client->roadmap->list([
            'board_id' => 3,
            'status' => 'planned',
            'page' => 1,
            'per_page' => 1,
        ]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$post], $firstPage->toArray());
        self::assertSame($firstPages, $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $lastPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([$secondPost], $lastPage->toArray());
        self::assertSame([], $lastPage->pages);
        self::assertFalse($lastPage->hasNextPage());
        self::assertNull($lastPage->nextPage());
        self::assertSame(2, $client->http->requestCount());

        foreach ([
            ['board_id' => '03'],
            ['status' => 'blocked'],
            ['q' => 'export'],
        ] as $filters) {
            try {
                $client->roadmap->list($filters);
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(422, $error->status);
                self::assertSame('invalid_record', $error->apiCode);
                self::assertSame('Invalid Feedback parameters', $error->getMessage());
                self::assertSame($invalid['errors'], $error->errors);
            }
        }

        $readonlyPage = $readonly->roadmap->list(['board_id' => 3]);

        self::assertInstanceOf(Page::class, $readonlyPage);
        self::assertSame([$post], $readonlyPage->toArray());
        self::assertSame([], $readonlyPage->pages);
        self::assertFalse($readonlyPage->hasNextPage());

        $retriedPage = $retrying->roadmap->list(['page' => 1]);

        self::assertInstanceOf(Page::class, $retriedPage);
        self::assertSame([$post], $retriedPage->toArray());
        self::assertSame([0.5], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);

        $requests = $client->http->requests();
        self::assertCount(5, $requests);
        $expected = [$firstUrl, $nextUrl, $boardFilterUrl, $statusFilterUrl, $unknownFilterUrl];
        foreach ($expected as $index => $url) {
            $this->assertRequest($requests[$index], 'GET', $url, null, 'Bearer tok');
        }
        $this->assertSingleRequest($readonly, 'GET', $readonlyUrl, null, 'Bearer sk-gist-read-only');
        $retryingRequests = $retrying->http->requests();
        self::assertCount(2, $retryingRequests);
        foreach ($retryingRequests as $request) {
            $this->assertRequest($request, 'GET', $retryUrl, null, 'Bearer tok');
        }
        $allRequests = array_merge(
            $requests,
            $readonly->http->requests(),
            $retryingRequests,
        );
        self::assertCount(8, $allRequests);
        foreach ($allRequests as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertStringNotContainsString('/boards', $request->url);
            self::assertStringNotContainsString('/posts', $request->url);
            self::assertStringNotContainsString('/ideas', $request->url);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
            self::assertArrayNotHasKey('Content-Length', $request->headers);
        }
    }

    public function testRES_407_roadmap_find_fetches_a_live_post_by_public_post_id_and_unwraps_the_post_envelope(): void
    {
        $client = new TestClient();
        $post = $this->post();
        $client->http->json(200, ['post' => $post, 'extra' => 'ignored']);

        $result = $client->roadmap->find(7);

        self::assertSame($post, $result);
        self::assertSame(7, $result['id']);
        self::assertSame('Export filtered reports', $result['title']);
        self::assertSame('<p>Download the selected rows.</p>', $result['body_html']);
        self::assertSame(3, $result['board_id']);
        self::assertSame('planned', $result['status']);
        self::assertSame(12, $result['votes']);
        self::assertSame('2026-12-20T10:00:00.000Z', $result['published_at']);
        $request = $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/roadmap/7', null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertStringNotContainsString('/posts', $request->url);
        self::assertStringNotContainsString('/ideas', $request->url);
    }

    public function testRES_408_roadmap_find_returns_404_for_unpublished_posts_and_covers_ids_encoding_permission_and_retries(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-ideas');
        $retrying = new TestClient(maxRetries: 2);
        $post = $this->post();
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Public_roadmap",
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $retriedPost = array_merge($post, ['id' => 9, 'title' => 'Post 9']);
        $client->http->json(404, $missing);
        $client->http->json(422, $invalid);
        $readonly->http->json(200, ['post' => $post]);
        $oauth->http->json(403, $forbidden);
        $retrying->http->json(503, $unavailable);
        $retrying->http->json(200, ['post' => $retriedPost]);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true)
                ? 'post_id is required'
                : 'post_id is invalid';
            $this->assertInvalidArgument(fn () => $client->roadmap->find($invalidId), $message);
        }
        self::assertSame(0, $client->http->requestCount());

        try {
            $client->roadmap->find(8);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Public_roadmap", $error->getMessage());
            self::assertSame($missing['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        try {
            $client->roadmap->find('bad.id');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
            self::assertSame($invalid['errors'], $error->errors);
        }
        self::assertSame($post, $readonly->roadmap->find(7));
        try {
            $oauth->roadmap->find(7);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-ideas', (string) $error);
        }
        self::assertSame($retriedPost, $retrying->roadmap->find(9));
        self::assertSame([0.5], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        $this->assertCredentialsHidden($client, ['tok']);
        $this->assertCredentialsHidden($readonly, ['sk-gist-read-only']);
        $this->assertCredentialsHidden($oauth, ['oauth-no-ideas']);
        $this->assertCredentialsHidden($retrying, ['tok']);

        $requests = $client->http->requests();
        self::assertCount(2, $requests);
        $this->assertRequest($requests[0], 'GET', 'https://api.getgist.com/roadmap/8', null, 'Bearer tok');
        $this->assertRequest($requests[1], 'GET', 'https://api.getgist.com/roadmap/bad%2Eid', null, 'Bearer tok');
        $this->assertSingleRequest($readonly, 'GET', 'https://api.getgist.com/roadmap/7', null, 'Bearer sk-gist-read-only');
        $this->assertSingleRequest($oauth, 'GET', 'https://api.getgist.com/roadmap/7', null, 'Bearer oauth-no-ideas');
        $retryingRequests = $retrying->http->requests();
        self::assertCount(2, $retryingRequests);
        $this->assertRequest($retryingRequests[0], 'GET', 'https://api.getgist.com/roadmap/9', null, 'Bearer tok');
        $this->assertRequest($retryingRequests[1], 'GET', 'https://api.getgist.com/roadmap/9', null, 'Bearer tok');
        $allRequests = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(6, $allRequests);
        foreach ($allRequests as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertStringNotContainsString('?', $request->url);
            self::assertStringNotContainsString('/posts', $request->url);
            self::assertStringNotContainsString('/ideas', $request->url);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
            self::assertArrayNotHasKey('Content-Length', $request->headers);
        }
    }

    public function testRoadmapListConfinesNextLinksStopsRepeatedLinksAndDoesNotPrefetchAfterCancellation(): void
    {
        $client = new TestClient();
        $post = $this->post();
        $secondPost = $this->secondPost();
        $foreignLink = 'https://evil.example/roadmap?page=2';
        $client->http->json(200, [
            'roadmap' => [$post],
            'pages' => ['next' => $foreignLink],
        ]);
        $client->http->json(200, [
            'roadmap' => [$secondPost],
            'pages' => ['next' => $foreignLink],
        ]);

        $page = $client->roadmap->list();
        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([$post, $secondPost], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('https://api.getgist.com/roadmap', $requests[0]->url);
        self::assertSame('https://api.getgist.com/roadmap?page=2', $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('GET', $request->method);
            self::assertStringNotContainsString('evil.example', $request->url);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        }

        $cancel = new TestClient();
        $cancel->http->json(200, [
            'roadmap' => [$post],
            'pages' => ['next' => 'https://api.getgist.com/roadmap?page=2'],
        ]);
        $cancelPage = $cancel->roadmap->list();
        foreach ($cancelPage->autoPagingIter() as $record) {
            self::assertSame($post, $record);
            break;
        }
        self::assertSame(1, $cancel->http->requestCount());
        self::assertSame([], $cancel->pauses);
    }

    public function testRoadmapExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(Roadmap::class, $client->roadmap);
        self::assertSame($client->roadmap, $client->roadmap);
        self::assertStringNotContainsString('tok', (string) $client->roadmap);
        self::assertStringNotContainsString('tok', var_export($client->roadmap, true));
        self::assertStringNotContainsString('tok', print_r($client->roadmap, true));
        self::assertSame(0, $client->http->requestCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function post(): array
    {
        return [
            'id' => 7,
            'title' => 'Export filtered reports',
            'body_html' => '<p>Download the selected rows.</p>',
            'board_id' => 3,
            'status' => 'planned',
            'votes' => 12,
            'published_at' => '2026-12-20T10:00:00.000Z',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondPost(): array
    {
        return array_merge($this->post(), [
            'id' => 8,
            'title' => 'Scheduled exports',
            'status' => 'in_progress',
        ]);
    }

    private function assertSingleRequest(
        TestClient $client,
        string $method,
        string $url,
        ?string $body,
        string $authorization = 'Bearer tok',
    ): HttpRequest {
        self::assertSame(1, $client->http->requestCount());
        $request = $client->http->lastRequest();

        return $this->assertRequest($request, $method, $url, $body, $authorization);
    }

    private function assertRequest(
        HttpRequest $request,
        string $method,
        string $url,
        ?string $body,
        string $authorization = 'Bearer tok',
    ): HttpRequest {
        self::assertSame($method, $request->method);
        self::assertSame($url, $request->url);
        self::assertSame($body, $request->body);
        self::assertSame($authorization, $request->headers['Authorization'] ?? null);
        if ($body === null) {
            self::assertArrayNotHasKey('Content-Type', $request->headers);
            self::assertArrayNotHasKey('Content-Length', $request->headers);
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }

        return $request;
    }

    /**
     * @param list<string> $credentials
     */
    private function assertCredentialsHidden(TestClient $client, array $credentials): void
    {
        foreach ([
            (string) $client,
            var_export($client, true),
            print_r($client, true),
            (string) $client->roadmap,
            var_export($client->roadmap, true),
            print_r($client->roadmap, true),
        ] as $text) {
            foreach ($credentials as $credential) {
                self::assertStringNotContainsString($credential, $text);
            }
        }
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
