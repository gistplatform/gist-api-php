<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\Boards;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BoardsTest extends TestCase
{
    public function testRES_401_boards_list_pages_boards_with_paging_only_parameters_and_returns_a_boards_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/boards?page=2&per_page=20';
        $pages = [
            'first' => 'https://api.getgist.com/boards?page=1&per_page=20',
            'last' => $url,
        ];
        $board = $this->board();
        $client->http->json(200, [
            'boards' => [$board],
            'total_count' => 1,
            'pages' => $pages,
        ]);

        $page = $client->boards->list(['page' => 2, 'per_page' => 20]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$board], $page->toArray());
        self::assertSame($pages, $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertFalse(property_exists($page, 'total_count'));
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertStringStartsWith('gist-api-php/1.1.0 php/', $request->headers['User-Agent'] ?? '');
        self::assertStringNotContainsString('board_id', $request->url);
    }

    public function testRES_402_boards_list_follows_pages_lazily_rejects_filters_and_allows_read_only_keys(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $firstUrl = 'https://api.getgist.com/boards?page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/boards?page=2&per_page=1';
        $filterUrl = 'https://api.getgist.com/boards?q=Feature+requests&board_id=3';
        $pagingUrl = 'https://api.getgist.com/boards?page=02';
        $readonlyUrl = 'https://api.getgist.com/boards?per_page=1';
        $firstPages = ['first' => $firstUrl, 'next' => $nextUrl, 'last' => $nextUrl];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $board = $this->board();
        $secondBoard = $this->secondBoard();
        $client->http->json(200, [
            'boards' => [$board],
            'total_count' => 2,
            'pages' => $firstPages,
        ]);
        $client->http->json(200, [
            'boards' => [$secondBoard],
            'total_count' => 2,
            'pages' => (object) [],
        ]);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $readonly->http->json(200, [
            'boards' => [$board],
            'total_count' => 1,
            'pages' => (object) [],
        ]);

        $firstPage = $client->boards->list(['page' => 1, 'per_page' => 1]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$board], $firstPage->toArray());
        self::assertSame($firstPages, $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $lastPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([$secondBoard], $lastPage->toArray());
        self::assertSame([], $lastPage->pages);
        self::assertFalse($lastPage->hasNextPage());
        self::assertNull($lastPage->nextPage());
        self::assertSame(2, $client->http->requestCount());

        foreach ([
            ['q' => 'Feature requests', 'board_id' => 3],
            ['page' => '02'],
        ] as $filters) {
            try {
                $client->boards->list($filters);
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(422, $error->status);
                self::assertSame('invalid_record', $error->apiCode);
                self::assertSame('Invalid Feedback parameters', $error->getMessage());
                self::assertSame($invalid['errors'], $error->errors);
            }
        }

        $readonlyPage = $readonly->boards->list(['per_page' => 1]);

        self::assertInstanceOf(Page::class, $readonlyPage);
        self::assertSame([$board], $readonlyPage->toArray());
        self::assertSame([], $readonlyPage->pages);
        self::assertFalse($readonlyPage->hasNextPage());
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);

        $requests = $client->http->requests();
        self::assertCount(4, $requests);
        $expected = [$firstUrl, $nextUrl, $filterUrl, $pagingUrl];
        foreach ($expected as $index => $url) {
            $this->assertRequest($requests[$index], 'GET', $url, null, 'Bearer tok');
        }
        $readonlyRequest = $this->assertSingleRequest(
            $readonly,
            'GET',
            $readonlyUrl,
            null,
            'Bearer sk-gist-read-only',
        );
        self::assertSame('Bearer sk-gist-read-only', $readonlyRequest->headers['Authorization'] ?? null);
    }

    public function testRES_403_boards_find_fetches_a_board_by_id_and_unwraps_the_board_envelope(): void
    {
        $client = new TestClient();
        $board = $this->board();
        $client->http->json(200, ['board' => $board, 'extra' => 'ignored']);

        $result = $client->boards->find(3);

        self::assertSame($board, $result);
        $request = $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/boards/3', null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
    }

    public function testRES_404_boards_find_allows_read_only_finds_and_surfaces_missing_permission_encoding_and_retry_rules(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-ideas');
        $retrying = new TestClient(maxRetries: 2);
        $board = $this->board();
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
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
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $retriedBoard = array_merge($board, ['id' => 5, 'name' => 'Board 5']);
        $readonly->http->json(200, ['board' => $board]);
        $oauth->http->json(403, $forbidden);
        $client->http->json(404, $missing);
        $client->http->json(422, $invalid);
        $retrying->http->json(503, $unavailable);
        $retrying->http->json(200, ['board' => $retriedBoard]);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->boards->find($invalidId), $message);
        }
        self::assertSame(0, $client->http->requestCount());

        self::assertSame($board, $readonly->boards->find(3));
        try {
            $oauth->boards->find(4);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-ideas', (string) $error);
        }
        try {
            $client->boards->find(99);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Public_roadmap", $error->getMessage());
            self::assertSame($missing['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        try {
            $client->boards->find('b/1 +@.v1');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
            self::assertSame($invalid['errors'], $error->errors);
        }
        self::assertSame($retriedBoard, $retrying->boards->find(5));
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
        $this->assertRequest(
            $requests[0],
            'GET',
            'https://api.getgist.com/boards/99',
            null,
            'Bearer tok',
        );
        $this->assertRequest(
            $requests[1],
            'GET',
            'https://api.getgist.com/boards/b%2F1%20%2B%40%2Ev1',
            null,
            'Bearer tok',
        );
        $this->assertSingleRequest(
            $readonly,
            'GET',
            'https://api.getgist.com/boards/3',
            null,
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'GET',
            'https://api.getgist.com/boards/4',
            null,
            'Bearer oauth-no-ideas',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(2, $retryingRequests);
        $this->assertRequest(
            $retryingRequests[0],
            'GET',
            'https://api.getgist.com/boards/5',
            null,
            'Bearer tok',
        );
        $this->assertRequest(
            $retryingRequests[1],
            'GET',
            'https://api.getgist.com/boards/5',
            null,
            'Bearer tok',
        );
        $total = count($requests)
            + count($readonly->http->requests())
            + count($oauth->http->requests())
            + count($retryingRequests);
        self::assertSame(6, $total);
        foreach (array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        ) as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertStringNotContainsString('?', $request->url);
            self::assertStringNotContainsString('/posts', $request->url);
            self::assertStringNotContainsString('/ideas', $request->url);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
    }

    public function testBoardsListConfinesNextLinksStopsRepeatedLinksAndDoesNotPrefetchAfterCancellation(): void
    {
        $client = new TestClient();
        $board = $this->board();
        $secondBoard = $this->secondBoard();
        $foreignLink = 'https://evil.example/boards?page=2';
        $client->http->json(200, [
            'boards' => [$board],
            'pages' => ['next' => $foreignLink],
        ]);
        $client->http->json(200, [
            'boards' => [$secondBoard],
            'pages' => ['next' => $foreignLink],
        ]);

        $page = $client->boards->list();
        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([$board, $secondBoard], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('https://api.getgist.com/boards', $requests[0]->url);
        self::assertSame('https://api.getgist.com/boards?page=2', $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('GET', $request->method);
            self::assertStringNotContainsString('evil.example', $request->url);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        }

        $cancel = new TestClient();
        $cancel->http->json(200, [
            'boards' => [$board],
            'pages' => ['next' => 'https://api.getgist.com/boards?page=2'],
        ]);
        $cancelPage = $cancel->boards->list();
        foreach ($cancelPage->autoPagingIter() as $record) {
            self::assertSame($board, $record);
            break;
        }
        self::assertSame(1, $cancel->http->requestCount());
        self::assertSame([], $cancel->pauses);
    }

    public function testBoardsExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(Boards::class, $client->boards);
        self::assertSame($client->boards, $client->boards);
        self::assertStringNotContainsString('tok', (string) $client->boards);
        self::assertStringNotContainsString('tok', var_export($client->boards, true));
        self::assertStringNotContainsString('tok', print_r($client->boards, true));
        self::assertSame(0, $client->http->requestCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function board(): array
    {
        return [
            'id' => 3,
            'name' => 'Feature requests',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondBoard(): array
    {
        return [
            'id' => 4,
            'name' => 'Integrations',
        ];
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
            (string) $client->boards,
            var_export($client->boards, true),
            print_r($client->boards, true),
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
