<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\AuthenticationError;
use Gist\Api\BadRequestError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class TicketsTest extends TestCase
{
    public function testRES_335_tickets_list_filters_by_kind_and_returns_a_tickets_list(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets?kind=internal&page=2&per_page=50&order_by=updated_at&order=desc';
        $pageMeta = ['first' => $url, 'last' => $url];
        $ticket = $this->ticket();
        $client->http->json(200, ['tickets' => [$ticket], 'pages' => $pageMeta]);

        $page = $client->tickets->list([
            'kind' => 'internal',
            'page' => 2,
            'per_page' => 50,
            'order_by' => 'updated_at',
            'order' => 'desc',
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$ticket], $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        self::assertFalse($page->hasNextPage());
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_336_tickets_list_treats_an_empty_object_as_empty_and_preserves_the_ascending_cursor_suffix(): void
    {
        $client = new TestClient();
        $emptyUrl = 'https://api.getgist.com/tickets?kind=customer';
        $cursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDdd.1735000001000000';
        $nextCursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDhd.1735000001000000';
        $cursorUrl = 'https://api.getgist.com/tickets?kind=internal&order_by=updated_at&order=asc'
            . '&starting_after=' . $cursor;
        $nextUrl = 'https://api.getgist.com/tickets?kind=internal&order_by=updated_at&order=asc'
            . '&starting_after=' . $nextCursor;
        $ticket = $this->ticket();
        $client->http->json(200, ['tickets' => (object) []]);
        $client->http->json(200, [
            'tickets' => [$ticket],
            'pages' => ['next' => $nextUrl, 'starting_after' => $nextCursor],
        ]);
        $client->http->json(200, ['tickets' => (object) []]);

        $empty = $client->tickets->list(['kind' => 'customer']);
        $cursorPage = $client->tickets->list([
            'kind' => 'internal',
            'order_by' => 'updated_at',
            'order' => 'asc',
            'starting_after' => $cursor,
        ]);

        self::assertInstanceOf(Page::class, $empty);
        self::assertSame([], $empty->toArray());
        self::assertTrue($empty->isEmpty());
        self::assertSame([], $empty->pages);
        self::assertFalse($empty->hasNextPage());
        self::assertNull($empty->nextPage());
        self::assertInstanceOf(Page::class, $cursorPage);
        self::assertSame([$ticket], $cursorPage->toArray());
        self::assertSame(['next' => $nextUrl, 'starting_after' => $nextCursor], $cursorPage->pages);
        self::assertTrue($cursorPage->hasNextPage());
        self::assertSame(2, $client->http->requestCount());

        $lastPage = $cursorPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([], $lastPage->toArray());
        self::assertSame([], $lastPage->pages);
        self::assertFalse($lastPage->hasNextPage());
        self::assertNull($lastPage->nextPage());
        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($emptyUrl, $requests[0]->url);
        self::assertSame($cursorUrl, $requests[1]->url);
        self::assertSame($nextUrl, $requests[2]->url);
        foreach ($requests as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
    }

    public function testRES_337_tickets_find_fetches_a_ticket_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $ticket = $this->ticket();
        $client->http->json(200, ['ticket' => $ticket, 'extra' => 'ignored']);

        $result = $client->tickets->find(7);

        self::assertSame($ticket, $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/tickets/7',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_338_tickets_find_raises_not_found_when_the_workspace_or_ticket_is_unavailable(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'not_found',
            'field' => 'id',
            'value' => '7',
            'message' => "Couldn't find Ticket",
        ]];
        $client->http->json(404, ['errors' => $errors]);

        try {
            $client->tickets->find(7);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Ticket", $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/tickets/7',
            null,
        );
    }

    public function testTicketReadsRejectInvalidIdsBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->ticketTypes->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->ticketTypes->find($invalid, ['archived' => true]),
                $message,
            );
            $this->assertInvalidArgument(fn () => $client->tickets->find($invalid), $message);
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testTicketReadsRaiseMappedErrorsForInvalidKindMissingCredentialsAndMissingScope(): void
    {
        $client = new TestClient();
        $kindUrl = 'https://api.getgist.com/tickets?kind=other';
        $statesUrl = 'https://api.getgist.com/ticket_states';
        $typesUrl = 'https://api.getgist.com/ticket_types';
        $client->http->json(400, [
            'errors' => [['code' => 'invalid_parameters', 'message' => 'Invalid kind']],
        ]);
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->raw(403, '');

        try {
            $client->tickets->list(['kind' => 'other']);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('Invalid kind', $error->getMessage());
        }
        try {
            $client->ticketStates->list();
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->ticketTypes->list();
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('HTTP 403', $error->getMessage());
        }
        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($kindUrl, $requests[0]->url);
        self::assertSame($statesUrl, $requests[1]->url);
        self::assertSame($typesUrl, $requests[2]->url);
    }

    public function testTicketListsSurfaceUnavailableWorkspaceAsNotFound(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'not_found',
            'field' => 'id',
            'value' => '7',
            'message' => "Couldn't find Ticket",
        ]];
        foreach ([
            'https://api.getgist.com/ticket_types',
            'https://api.getgist.com/ticket_states',
            'https://api.getgist.com/tickets',
        ] as $url) {
            $client->http->json(404, ['errors' => $errors]);
            try {
                if ($url === 'https://api.getgist.com/ticket_types') {
                    $client->ticketTypes->list();
                } elseif ($url === 'https://api.getgist.com/ticket_states') {
                    $client->ticketStates->list();
                } else {
                    $client->tickets->list();
                }
                self::fail('Expected NotFoundError');
            } catch (NotFoundError $error) {
                self::assertSame(404, $error->status);
                self::assertSame('not_found', $error->apiCode);
                self::assertSame("Couldn't find Ticket", $error->getMessage());
            }
        }
        self::assertSame(3, $client->http->requestCount());
    }

    public function testTicketReadsRaiseUnprocessableEntityForHttp200ErrorBodies(): void
    {
        $client = new TestClient();
        for ($i = 0; $i < 5; $i++) {
            $client->http->json(200, ['errors' => ['Something went wrong']]);
        }

        $calls = [
            fn () => $client->ticketTypes->list(),
            fn () => $client->ticketTypes->find(7),
            fn () => $client->ticketStates->list(),
            fn () => $client->tickets->list(),
            fn () => $client->tickets->find(7),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(200, $error->status);
                self::assertSame('Something went wrong', $error->getMessage());
            }
        }
        self::assertSame(5, $client->http->requestCount());
    }

    public function testTicketReadsRetryGet503Once(): void
    {
        $client = new TestClient(maxRetries: 1);
        $state = [
            'id' => 3,
            'category' => 'submitted',
            'team_label' => 'New',
            'customer_label' => 'Received',
            'archived' => false,
        ];
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $client->http->json(200, ['ticket_states' => [$state]]);

        $page = $client->ticketStates->list();

        self::assertSame([$state], $page->toArray());
        self::assertSame(2, $client->http->requestCount());
        self::assertSame(1, count($client->pauses));
        self::assertSame(0.5, $client->pauses[0]);
        $requests = $client->http->requests();
        self::assertSame('https://api.getgist.com/ticket_states', $requests[0]->url);
        self::assertSame('https://api.getgist.com/ticket_states', $requests[1]->url);
    }

    public function testTicketsListSendsSortAndOmitsNullFilters(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets?sort=created_at&order=asc&kind=customer';
        $client->http->json(200, ['tickets' => [], 'pages' => (object) []]);

        $page = $client->tickets->list([
            'sort' => 'created_at',
            'order' => 'asc',
            'kind' => 'customer',
            'page' => null,
            'per_page' => null,
            'starting_after' => null,
        ]);

        self::assertSame([], $page->toArray());
        self::assertSame([], $page->pages);
        $this->assertSingleRequest($client, 'GET', $url, null);
    }

    public function testTicketsAutoPagingPreservesCursorFiltersToEmptyFinalPage(): void
    {
        $client = new TestClient();
        $cursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDld.1735000002000000';
        $nextCursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDEwXQ.1735000003000000';
        $firstUrl = 'https://api.getgist.com/tickets?kind=internal&order_by=updated_at&order=asc'
            . '&starting_after=' . $cursor;
        $nextUrl = 'https://api.getgist.com/tickets?kind=internal&order_by=updated_at&order=asc'
            . '&starting_after=' . $nextCursor;
        $ticket = $this->ticket();
        $client->http->json(200, [
            'tickets' => [$ticket],
            'pages' => ['next' => $nextUrl, 'starting_after' => $nextCursor],
        ]);
        $client->http->json(200, ['tickets' => (object) []]);

        $page = $client->tickets->list([
            'kind' => 'internal',
            'order_by' => 'updated_at',
            'order' => 'asc',
            'starting_after' => $cursor,
        ]);
        $collected = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([$ticket], $collected);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($firstUrl, $requests[0]->url);
        self::assertSame($nextUrl, $requests[1]->url);
    }

    public function testRES_339_tickets_search_posts_nested_filter_query_with_time_filters_and_returns_a_tickets_list(): void
    {
        $client = new TestClient('sk-gist-read-only');
        $filter = [
            [
                'criteria' => [
                    ['key' => 'kind', 'operator' => '=', 'value' => 'internal'],
                    ['key' => 'title', 'operator' => '~', 'value' => 'refund'],
                ],
            ],
            ['criteria' => [['key' => 'ticket_state_id', 'operator' => 'IN', 'value' => [3, 5]]]],
        ];
        $url = 'https://api.getgist.com/tickets/search?page=2&per_page=10&order_by=created_at'
            . '&order=asc&created_since=1735000000&updated_since=1735000100';
        $pageMeta = ['first' => $url, 'last' => $url];
        $ticket = $this->ticket();
        $body = '{"filter_query":[{"criteria":[{"key":"kind","operator":"=","value":"internal"},'
            . '{"key":"title","operator":"~","value":"refund"}]},'
            . '{"criteria":[{"key":"ticket_state_id","operator":"IN","value":[3,5]}]}]}';
        $client->http->json(200, ['tickets' => [$ticket], 'pages' => $pageMeta]);

        $page = $client->tickets->search($filter, [
            'page' => 2,
            'per_page' => 10,
            'order_by' => 'created_at',
            'order' => 'asc',
            'created_since' => 1735000000,
            'updated_since' => 1735000100,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$ticket], $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer sk-gist-read-only', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('POST', $client->http->lastRequest()->method);
    }

    public function testRES_340_tickets_search_reposts_the_same_original_body_across_cursor_pages_and_stops_at_an_empty_tickets_object(): void
    {
        $client = new TestClient('sk-gist-read-only');
        $filter = [
            ['criteria' => [['key' => 'title', 'operator' => '~', 'value' => 'refund']]],
            ['criteria' => [['key' => 'ticket_state_id', 'operator' => 'IN', 'value' => [3, 5]]]],
        ];
        $payload = '{"filter_query":[{"criteria":[{"key":"title","operator":"~","value":"refund"}]},'
            . '{"criteria":[{"key":"ticket_state_id","operator":"IN","value":[3,5]}]}]}';
        $ticket = $this->ticket();
        $otherTicket = array_merge($ticket, ['id' => 8, 'number' => 43, 'title' => 'Billing']);
        $cursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDdd.1735000001000000';
        $nextCursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMDAwMDAwMDAwLDhd.1735000001000000';
        $baseUrl = 'https://api.getgist.com/tickets/search?order_by=updated_at&order=asc&per_page=2'
            . '&created_since=1735000000&updated_since=1735000100';
        $nextUrl = $baseUrl . '&starting_after=' . $cursor;
        $lastUrl = $baseUrl . '&starting_after=' . $nextCursor;
        $client->http->json(200, ['tickets' => (object) []]);
        $client->http->json(200, [
            'tickets' => [$ticket],
            'pages' => ['next' => $nextUrl, 'starting_after' => $cursor],
        ]);
        $client->http->json(200, [
            'tickets' => [$otherTicket],
            'pages' => ['next' => $lastUrl, 'starting_after' => $nextCursor],
        ]);
        $client->http->json(200, ['tickets' => (object) []]);

        $empty = $client->tickets->search();
        $firstPage = $client->tickets->search($filter, [
            'order_by' => 'updated_at',
            'order' => 'asc',
            'per_page' => 2,
            'created_since' => 1735000000,
            'updated_since' => 1735000100,
        ]);

        self::assertInstanceOf(Page::class, $empty);
        self::assertSame([], $empty->toArray());
        self::assertTrue($empty->isEmpty());
        self::assertSame([], $empty->pages);
        self::assertFalse($empty->hasNextPage());
        self::assertNull($empty->nextPage());
        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$ticket], $firstPage->toArray());
        self::assertSame(['next' => $nextUrl, 'starting_after' => $cursor], $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(2, $client->http->requestCount());
        self::assertSame('https://api.getgist.com/tickets/search', $client->http->requests()[0]->url);
        self::assertSame('{"filter_query":[]}', $client->http->requests()[0]->body);
        self::assertSame($baseUrl, $client->http->requests()[1]->url);
        self::assertSame($payload, $client->http->requests()[1]->body);

        $filter[0]['criteria'][0]['value'] = 'tampered';
        $filter[1]['criteria'][0]['value'][] = 99;

        $secondPage = $firstPage->nextPage();
        self::assertInstanceOf(Page::class, $secondPage);
        self::assertSame([$otherTicket], $secondPage->toArray());
        self::assertSame(['next' => $lastUrl, 'starting_after' => $nextCursor], $secondPage->pages);
        self::assertTrue($secondPage->hasNextPage());
        self::assertSame(3, $client->http->requestCount());
        self::assertSame($nextUrl, $client->http->requests()[2]->url);
        self::assertSame($payload, $client->http->requests()[2]->body);

        $thirdPage = $secondPage->nextPage();
        self::assertInstanceOf(Page::class, $thirdPage);
        self::assertSame([], $thirdPage->toArray());
        self::assertSame([], $thirdPage->pages);
        self::assertFalse($thirdPage->hasNextPage());
        self::assertNull($thirdPage->nextPage());
        self::assertSame(4, $client->http->requestCount());
        self::assertSame($lastUrl, $client->http->requests()[3]->url);
        self::assertSame($payload, $client->http->requests()[3]->body);

        $expectedUrls = [
            'https://api.getgist.com/tickets/search',
            $baseUrl,
            $nextUrl,
            $lastUrl,
        ];
        $expectedBodies = ['{"filter_query":[]}', $payload, $payload, $payload];
        foreach ($client->http->requests() as $index => $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($expectedUrls[$index], $request->url);
            self::assertSame($expectedBodies[$index], $request->body);
            self::assertSame('Bearer sk-gist-read-only', $request->headers['Authorization'] ?? null);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testTicketSearchAutoPagingStopsWhenNextLinkRepeats(): void
    {
        $client = new TestClient();
        $filter = [['criteria' => [['key' => 'kind', 'operator' => '=', 'value' => 'internal']]]];
        $payload = '{"filter_query":[{"criteria":[{"key":"kind","operator":"=","value":"internal"}]}]}';
        $firstUrl = 'https://api.getgist.com/tickets/search?per_page=1';
        $nextUrl = 'https://api.getgist.com/tickets/search?per_page=1&starting_after=repeat';
        $ticket = $this->ticket();
        $otherTicket = array_merge($ticket, ['id' => 8, 'number' => 43, 'title' => 'Billing']);
        $client->http->json(200, [
            'tickets' => [$ticket],
            'pages' => ['next' => $nextUrl],
        ]);
        $client->http->json(200, [
            'tickets' => [$otherTicket],
            'pages' => ['next' => $nextUrl],
        ]);

        $page = $client->tickets->search($filter, ['per_page' => 1]);
        self::assertSame(1, $client->http->requestCount());
        $iterator = $page->autoPagingIter();
        self::assertSame(1, $client->http->requestCount());
        $records = iterator_to_array($iterator, false);

        self::assertSame([$ticket, $otherTicket], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($firstUrl, $requests[0]->url);
        self::assertSame($nextUrl, $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($payload, $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testTicketSearchAutoPagingStopsAtAnEmptyTicketsObject(): void
    {
        $client = new TestClient();
        $filter = [['criteria' => [['key' => 'title', 'operator' => '~', 'value' => 'billing']]]];
        $payload = '{"filter_query":[{"criteria":[{"key":"title","operator":"~","value":"billing"}]}]}';
        $nextUrl = 'https://api.getgist.com/tickets/search?per_page=1&starting_after=cursor.bound';
        $ticket = $this->ticket();
        $client->http->json(200, [
            'tickets' => [$ticket],
            'pages' => ['next' => $nextUrl],
        ]);
        $client->http->json(200, ['tickets' => (object) []]);

        $page = $client->tickets->search($filter, ['per_page' => 1]);
        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([$ticket], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('https://api.getgist.com/tickets/search?per_page=1', $requests[0]->url);
        self::assertSame($nextUrl, $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($payload, $request->body);
        }
    }

    public function testTicketSearchDoesNotRetry503EvenWithRetriesEnabled(): void
    {
        $client = new TestClient('sk-gist-read-only', maxRetries: 2);
        $url = 'https://api.getgist.com/tickets/search?page=1';
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);

        try {
            $client->tickets->search([], ['page' => 1]);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
        self::assertSame([], $client->pauses);
        $request = $client->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame($url, $request->url);
        self::assertSame('{"filter_query":[]}', $request->body);
        self::assertSame('Bearer sk-gist-read-only', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testTicketSearchRaisesMappedErrorsForInvalidInputCredentialsScopeAndUnavailableWorkspaces(): void
    {
        $client = new TestClient();
        $urls = [
            'invalid_filter' => 'https://api.getgist.com/tickets/search?page=1',
            'pagination' => 'https://api.getgist.com/tickets/search?page=0',
            'unauthorized' => 'https://api.getgist.com/tickets/search?order=desc',
            'forbidden' => 'https://api.getgist.com/tickets/search?order=asc',
            'missing' => 'https://api.getgist.com/tickets/search?per_page=1',
            'errors' => 'https://api.getgist.com/tickets/search?per_page=2',
        ];
        $client->http->json(400, [
            'errors' => [[
                'code' => 'invalid_parameters',
                'message' => 'filter_query must be an array of blocks with criteria',
            ]],
        ]);
        $client->http->json(400, [
            'errors' => [['code' => 'invalid_parameters', 'message' => 'Invalid ticket pagination']],
        ]);
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->json(403, [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Forbidden']],
        ]);
        $client->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'field' => 'id',
                'value' => null,
                'message' => "Couldn't find Ticket",
            ]],
        ]);
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->tickets->search('bad', ['page' => 1]);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('filter_query must be an array of blocks with criteria', $error->getMessage());
        }
        try {
            $client->tickets->search([], ['page' => 0]);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('Invalid ticket pagination', $error->getMessage());
        }
        try {
            $client->tickets->search([], ['order' => 'desc']);
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->tickets->search([], ['order' => 'asc']);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Forbidden', $error->getMessage());
        }
        try {
            $client->tickets->search([], ['per_page' => 1]);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Ticket", $error->getMessage());
        }
        try {
            $client->tickets->search([], ['per_page' => 2]);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame(6, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame(array_values($urls), array_map(
            static fn (HttpRequest $request): string => $request->url,
            $requests,
        ));
        $expectedBodies = [
            '{"filter_query":"bad"}',
            '{"filter_query":[]}',
            '{"filter_query":[]}',
            '{"filter_query":[]}',
            '{"filter_query":[]}',
            '{"filter_query":[]}',
        ];
        foreach ($requests as $index => $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($expectedBodies[$index], $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testTicketSearchNextPageKeepsOriginalFilterObjectValues(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'tickets' => [],
            'pages' => ['next' => '/tickets/search?page=2'],
        ]);
        $client->http->json(200, ['tickets' => []]);
        $filter = (object) ['value' => 'original'];
        $page = $client->tickets->search([[$filter]]);
        $original = $client->http->lastRequest()->body;
        self::assertSame('{"filter_query":[[{"value":"original"}]]}', $original);
        self::assertSame(1, $client->http->requestCount());

        $filter->value = 'changed';

        $next = $page->nextPage();
        self::assertInstanceOf(Page::class, $next);
        self::assertSame(2, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tickets/search?page=2', $request->url);
        self::assertSame($original, $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_341_tickets_create_posts_a_customer_ticket_with_contact_message_actor_and_fields_and_unwraps_the_201_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets';
        $customerTicket = array_merge($this->ticket(), [
            'id' => 7,
            'kind' => 'customer',
            'title' => 'Refund',
            'description' => 'Charged twice',
            'company_id' => 12,
            'team_assigned_id' => null,
            'linked_conversation_id' => null,
        ]);
        $fields = ['14' => 'Size', '15' => true];
        $body = '{"ticket_type_id":9,"ticket_state_id":3,"company_id":12,"title":"Refund",'
            . '"description":"Charged twice","fields":{"14":"Size","15":true},"skip_notifications":false,'
            . '"contact":{"email":"ada@example.com"},'
            . '"message":{"body":"I was charged twice","from":{"type":"contact"}},"teammate_id":5}';
        $client->http->json(201, ['ticket' => $customerTicket]);

        $result = $client->tickets->create(
            ticket_type_id: 9,
            ticket_state_id: 3,
            company_id: 12,
            title: 'Refund',
            description: 'Charged twice',
            fields: $fields,
            skip_notifications: false,
            contact: ['email' => 'ada@example.com'],
            message: ['body' => 'I was charged twice', 'from' => ['type' => 'contact']],
            teammate_id: 5,
        );

        self::assertSame($customerTicket, $result);
        self::assertSame(['14' => 'Size', '15' => true], $fields);
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_342_tickets_create_creates_internal_tickets_with_omitted_and_explicit_null_team_and_a_customer_message_from_a_teammate(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets';
        $internalTicket = array_merge($this->ticket(), [
            'id' => 8,
            'title' => 'Stock',
            'team_assigned_id' => 6,
            'teammate_assigned_id' => 5,
        ]);
        $nullTeamTicket = array_merge($internalTicket, ['id' => 9, 'team_assigned_id' => null]);
        $customerTicket = array_merge($this->ticket(), [
            'id' => 10,
            'kind' => 'customer',
            'title' => 'Follow up',
            'team_assigned_id' => null,
            'teammate_assigned_id' => null,
        ]);
        $client->http->json(201, ['ticket' => $internalTicket]);
        $client->http->json(201, ['ticket' => $nullTeamTicket]);
        $client->http->json(201, ['ticket' => $customerTicket]);

        $first = $client->tickets->create(
            ticket_type_id: 10,
            title: 'Stock',
            contact: ['id' => 42],
            conversation_id: 77,
            teammate_assigned_id: 5,
            from: ['type' => 'bot'],
        );
        $second = $client->tickets->create(
            ticket_type_id: 10,
            title: 'Stock',
            contact: ['id' => 42],
            conversation_id: 77,
            team_assigned_id: null,
            teammate_assigned_id: 5,
            from: ['type' => 'bot'],
        );
        $third = $client->tickets->create(
            ticket_type_id: 9,
            title: 'Follow up',
            contact: ['user_id' => 'buyer-1'],
            message: [
                'body' => 'We are on it',
                'from' => ['type' => 'teammate', 'email' => 'ada@example.com'],
            ],
            email: 'ada@example.com',
            skip_notifications: false,
        );

        self::assertSame(6, $first['team_assigned_id']);
        self::assertArrayHasKey('team_assigned_id', $second);
        self::assertNull($second['team_assigned_id']);
        self::assertSame($customerTicket, $third);
        self::assertSame(3, $client->http->requestCount());
        $expectedBodies = [
            '{"ticket_type_id":10,"title":"Stock","contact":{"id":42},"conversation_id":77,'
                . '"teammate_assigned_id":5,"from":{"type":"bot"}}',
            '{"ticket_type_id":10,"title":"Stock","contact":{"id":42},"conversation_id":77,'
                . '"team_assigned_id":null,"teammate_assigned_id":5,"from":{"type":"bot"}}',
            '{"ticket_type_id":9,"title":"Follow up","contact":{"user_id":"buyer-1"},'
                . '"message":{"body":"We are on it","from":{"type":"teammate","email":"ada@example.com"}},'
                . '"email":"ada@example.com","skip_notifications":false}',
        ];
        foreach ($client->http->requests() as $index => $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($url, $request->url);
            self::assertSame($expectedBodies[$index], $request->body);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testRES_345_tickets_update_patches_ticket_attributes_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7';
        $updated = array_merge($this->ticket(), [
            'title' => 'Recount',
            'description' => null,
            'company_id' => 12,
        ]);
        $body = '{"title":"Recount","description":null,"company_id":12,"ticket_state_id":3,'
            . '"ticket_type_id":9,"from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $updated]);

        $result = $client->tickets->update(
            7,
            title: 'Recount',
            description: null,
            company_id: 12,
            ticket_state_id: 3,
            ticket_type_id: 9,
            from: ['type' => 'bot'],
        );

        self::assertSame($updated, $result);
        $request = $this->assertSingleRequest($client, 'PATCH', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_346_tickets_update_preserves_false_skip_notifications_and_custom_fields_without_adding_contact_message_or_assignment_overrides(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7';
        $fields = ['14' => 'Billing', '15' => null, '16' => 3, '17' => false];
        $updated = array_merge($this->ticket(), ['title' => 'Recount']);
        $body = '{"title":"Recount","fields":{"14":"Billing","15":null,"16":3,"17":false},'
            . '"skip_notifications":false,"from":{"type":"teammate","teammate_id":5}}';
        $client->http->json(200, ['ticket' => $updated]);

        $result = $client->tickets->update(
            7,
            title: 'Recount',
            fields: $fields,
            skip_notifications: false,
            from: ['type' => 'teammate', 'teammate_id' => 5],
        );

        self::assertSame($updated, $result);
        self::assertSame(['14' => 'Billing', '15' => null, '16' => 3, '17' => false], $fields);
        $request = $this->assertSingleRequest($client, 'PATCH', $url, $body);
        $decoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        foreach (['contact', 'message', 'conversation_id', 'team_assigned_id', 'teammate_assigned_id'] as $forbidden) {
            self::assertArrayNotHasKey($forbidden, $decoded);
        }
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testTicketWritesRejectInvalidUpdateIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->tickets->update($invalid, title: 'Changed'), $message);
        }
        try {
            $client->tickets->create('bad');
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testTicketWritesMapValidationScopeDenialAndNeverReplayLostWrites(): void
    {
        $client = new TestClient();
        $createUrl = 'https://api.getgist.com/tickets';
        $updateUrl = 'https://api.getgist.com/tickets/7';
        $invalidPayload = '{"ticket_type_id":9,"title":"","contact":{"id":42}}';
        $deniedPayload = '{"ticket_type_id":9,"title":"Denied","contact":{"id":42}}';
        $validationError = [
            'code' => 'not_valid',
            'field' => 'title',
            'value' => null,
            'message' => 'Enter a title.',
        ];
        $client->http->json(422, ['errors' => [$validationError]]);
        $client->http->json(403, ['errors' => [['code' => 'action_forbidden', 'message' => 'Forbidden']]]);
        $client->http->json(403, ['errors' => [['code' => 'action_forbidden', 'message' => 'Forbidden']]]);

        try {
            $client->tickets->create(ticket_type_id: 9, title: '', contact: ['id' => 42]);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Enter a title.', $error->getMessage());
            self::assertSame([$validationError], $error->errors);
        }
        try {
            $client->tickets->create(ticket_type_id: 9, title: 'Denied', contact: ['id' => 42]);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Forbidden', $error->getMessage());
        }
        try {
            $client->tickets->update(7, title: 'Denied');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Forbidden', $error->getMessage());
        }
        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('POST', $requests[0]->method);
        self::assertSame($createUrl, $requests[0]->url);
        self::assertSame($invalidPayload, $requests[0]->body);
        self::assertSame('POST', $requests[1]->method);
        self::assertSame($createUrl, $requests[1]->url);
        self::assertSame($deniedPayload, $requests[1]->body);
        self::assertSame('PATCH', $requests[2]->method);
        self::assertSame($updateUrl, $requests[2]->url);
        self::assertSame('{"title":"Denied"}', $requests[2]->body);

        $retrying = new TestClient(maxRetries: 2);
        $cause = new RuntimeException('read timed out');
        $lostCreate = '{"ticket_type_id":9,"title":"Lost","contact":{"id":42}}';
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $retrying->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);

        try {
            $retrying->tickets->create(ticket_type_id: 9, title: 'Lost', contact: ['id' => 42]);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        try {
            $retrying->tickets->update(8, title: 'Lost');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        try {
            $retrying->tickets->update(9, title: 'Unavailable');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }

        self::assertSame(3, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $retryingRequests = $retrying->http->requests();
        self::assertSame('POST', $retryingRequests[0]->method);
        self::assertSame($createUrl, $retryingRequests[0]->url);
        self::assertSame($lostCreate, $retryingRequests[0]->body);
        self::assertSame('PATCH', $retryingRequests[1]->method);
        self::assertSame('https://api.getgist.com/tickets/8', $retryingRequests[1]->url);
        self::assertSame('{"title":"Lost"}', $retryingRequests[1]->body);
        self::assertSame('PATCH', $retryingRequests[2]->method);
        self::assertSame('https://api.getgist.com/tickets/9', $retryingRequests[2]->url);
        self::assertSame('{"title":"Unavailable"}', $retryingRequests[2]->body);
    }

    public function testRES_347_tickets_messages_requests_notes_with_paging_filters_and_returns_a_messages_list(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/messages?page=2&per_page=50&order_by=created_at&order=desc';
        $pageMeta = ['first' => $url, 'last' => $url];
        $note = $this->note();
        $client->http->json(200, ['messages' => [$note], 'pages' => $pageMeta]);

        $page = $client->tickets->messages(7, [
            'page' => 2,
            'per_page' => 50,
            'order_by' => 'created_at',
            'order' => 'desc',
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$note], $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        self::assertFalse($page->hasNextPage());
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_348_tickets_messages_preserves_cursor_order_and_returns_an_empty_messages_array_page(): void
    {
        $client = new TestClient();
        $cursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMTUwMDAwMDAwLDdd.1735000200000000';
        $nextCursor = 'WyJ1cGRhdGVkX2F0IiwiYXNjIiwxNzM1MDAwMTAwMDAwMDAwLDZd.1735000200000000';
        $url = 'https://api.getgist.com/tickets/7/messages?per_page=1&order_by=updated_at&order=asc'
            . '&starting_after=' . $cursor;
        $nextUrl = 'https://api.getgist.com/tickets/7/messages?per_page=1&order_by=updated_at&order=asc'
            . '&starting_after=' . $nextCursor;
        $note = $this->note();
        $client->http->json(200, [
            'messages' => [$note],
            'pages' => ['next' => $nextUrl, 'starting_after' => $cursor],
        ]);
        $client->http->json(200, ['messages' => [], 'pages' => (object) []]);

        $firstPage = $client->tickets->messages(7, [
            'per_page' => 1,
            'order_by' => 'updated_at',
            'order' => 'asc',
            'starting_after' => $cursor,
        ]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$note], $firstPage->toArray());
        self::assertSame(['next' => $nextUrl, 'starting_after' => $cursor], $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $emptyPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $emptyPage);
        self::assertSame([], $emptyPage->toArray());
        self::assertSame([], $emptyPage->pages);
        self::assertFalse($emptyPage->hasNextPage());
        self::assertNull($emptyPage->nextPage());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($url, $requests[0]->url);
        self::assertSame($nextUrl, $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
    }

    public function testRES_349_tickets_add_note_posts_a_private_note_with_actor_and_unwraps_the_message_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/messages';
        $body = '{"teammate_id":5,"body":"Stock checked","message_type":"note"}';
        $note = $this->note();
        $client->http->json(200, ['message' => $note, 'extra' => 'ignored']);

        $result = $client->tickets->addNote(7, teammate_id: 5, body: 'Stock checked', message_type: 'note');

        self::assertSame($note, $result);
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_350_tickets_add_note_accepts_bot_and_email_actors_and_rejects_a_public_reply(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/messages';
        $botNote = array_merge($this->note(), [
            'id' => 22,
            'author' => ['type' => 'bot'],
            'body' => 'Automated note',
        ]);
        $humanNote = array_merge($this->note(), ['id' => 23, 'body' => 'Reviewing']);
        $botPayload = '{"from":{"type":"bot"},"body":"Automated note"}';
        $humanPayload = '{"email":"ada@example.com","body":"Reviewing"}';
        $replyPayload = '{"teammate_id":5,"body":"Public?","message_type":"reply"}';
        $client->http->json(200, ['message' => $botNote]);
        $client->http->json(200, ['message' => $humanNote]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'internal_ticket_notes_only', 'message' => 'Internal tickets accept notes only.'],
            ],
        ]);

        $botResult = $client->tickets->addNote(7, from: ['type' => 'bot'], body: 'Automated note');
        $humanResult = $client->tickets->addNote(7, email: 'ada@example.com', body: 'Reviewing');

        self::assertSame($botNote, $botResult);
        self::assertSame(['type' => 'bot'], $botResult['author']);
        self::assertSame($humanNote, $humanResult);
        self::assertSame(
            ['type' => 'teammate', 'id' => 5, 'email' => 'ada@example.com'],
            $humanResult['author'],
        );
        try {
            $client->tickets->addNote(7, teammate_id: 5, body: 'Public?', message_type: 'reply');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('internal_ticket_notes_only', $error->apiCode);
            self::assertSame('Internal tickets accept notes only.', $error->getMessage());
        }

        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        $expectedBodies = [$botPayload, $humanPayload, $replyPayload];
        foreach ($requests as $index => $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($url, $request->url);
            self::assertSame($expectedBodies[$index], $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testRES_351_tickets_assign_assigns_a_teammate_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/assign';
        $assigned = array_merge($this->ticket(), [
            'teammate_assigned_id' => 5,
            'team_assigned_id' => null,
        ]);
        $body = '{"assignee_id":5,"from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $assigned, 'extra' => 'ignored']);

        $result = $client->tickets->assign(7, assignee_id: 5, from: ['type' => 'bot']);

        self::assertSame($assigned, $result);
        self::assertSame(5, $result['teammate_assigned_id']);
        self::assertNull($result['team_assigned_id']);
        $request = $this->assertSingleRequest($client, 'PATCH', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_352_tickets_assign_assigns_a_team_and_clears_the_assignment_with_explicit_null(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/assign';
        $teamTicket = array_merge($this->ticket(), [
            'team_assigned_id' => 9,
            'teammate_assigned_id' => null,
        ]);
        $unassigned = array_merge($this->ticket(), [
            'team_assigned_id' => null,
            'teammate_assigned_id' => null,
        ]);
        $teamBody = '{"assignee_id":9,"assignee_type":"team"}';
        $nullBody = '{"assignee_id":null}';
        $client->http->json(200, ['ticket' => $teamTicket]);
        $client->http->json(200, ['ticket' => $unassigned]);

        $teamResult = $client->tickets->assign(7, assignee_id: 9, assignee_type: 'team');
        $clearedResult = $client->tickets->assign(7, assignee_id: null);

        self::assertSame(9, $teamResult['team_assigned_id']);
        self::assertNull($teamResult['teammate_assigned_id']);
        self::assertNull($clearedResult['team_assigned_id']);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('PATCH', $requests[0]->method);
        self::assertSame($url, $requests[0]->url);
        self::assertSame($teamBody, $requests[0]->body);
        self::assertSame('PATCH', $requests[1]->method);
        self::assertSame($url, $requests[1]->url);
        self::assertSame($nullBody, $requests[1]->body);
    }

    public function testRES_353_tickets_change_status_closes_a_ticket_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/status';
        $closed = array_merge($this->ticket(), ['state' => 'closed', 'snoozed_until' => null]);
        $body = '{"state":"closed","from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $closed, 'extra' => 'ignored']);

        $result = $client->tickets->changeStatus(7, state: 'closed', from: ['type' => 'bot']);

        self::assertSame($closed, $result);
        self::assertSame('closed', $result['state']);
        self::assertNull($result['snoozed_until']);
        $request = $this->assertSingleRequest($client, 'PATCH', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_354_tickets_change_status_snoozes_until_an_explicit_timestamp_and_surfaces_the_customer_ticket_refusal(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/status';
        $customerUrl = 'https://api.getgist.com/tickets/8/status';
        $wake = 1_800_000_000;
        $snoozed = array_merge($this->ticket(), ['state' => 'snoozed', 'snoozed_until' => $wake]);
        $payload = '{"state":"snoozed","snooze_until":1800000000,"email":"ada@example.com"}';
        $otherPayload = '{"state":"closed","teammate_id":5}';
        $client->http->json(200, ['ticket' => $snoozed]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'use_conversation', 'message' => 'Use the conversation for this customer ticket.'],
            ],
        ]);

        $result = $client->tickets->changeStatus(
            7,
            state: 'snoozed',
            snooze_until: $wake,
            email: 'ada@example.com',
        );

        self::assertSame('snoozed', $result['state']);
        self::assertSame($wake, $result['snoozed_until']);
        try {
            $client->tickets->changeStatus(8, state: 'closed', teammate_id: 5);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('use_conversation', $error->apiCode);
            self::assertSame('Use the conversation for this customer ticket.', $error->getMessage());
        }

        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('PATCH', $requests[0]->method);
        self::assertSame($url, $requests[0]->url);
        self::assertSame($payload, $requests[0]->body);
        self::assertSame('PATCH', $requests[1]->method);
        self::assertSame($customerUrl, $requests[1]->url);
        self::assertSame($otherPayload, $requests[1]->body);
    }

    public function testTicketPrivateActivityRejectsInvalidTicketIdsBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true)
                ? 'ticket_id is required'
                : 'ticket_id is invalid';
            $this->assertInvalidArgument(fn () => $client->tickets->messages($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->tickets->addNote($invalid, body: 'Note'),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->tickets->assign($invalid, assignee_id: 5),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->tickets->changeStatus($invalid, state: 'closed'),
                $message,
            );
        }
        foreach ([
            fn () => $client->tickets->addNote(7, 'bad'),
            fn () => $client->tickets->assign(7, 'bad'),
            fn () => $client->tickets->changeStatus(7, 'bad'),
        ] as $call) {
            try {
                $call();
                self::fail('Expected TypeError');
            } catch (TypeError $exception) {
                self::assertSame('attributes must be an associative array', $exception->getMessage());
            }
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testTicketPrivateActivityMapsPagingAuthScopeUnavailableValidationAndCustomerRefusal(): void
    {
        $client = new TestClient();
        $messagesUrl = 'https://api.getgist.com/tickets/7/messages?page=0';
        $noteUrl = 'https://api.getgist.com/tickets/8/messages';
        $assignUrl = 'https://api.getgist.com/tickets/7/assign';
        $statusUrl = 'https://api.getgist.com/tickets/9/status';
        $customerUrl = 'https://api.getgist.com/tickets/10/messages';
        $authBody = '{"email":"ada@example.com","body":"Note"}';
        $blankBody = '{"teammate_id":5,"body":" "}';
        $client->http->json(400, [
            'errors' => [['code' => 'invalid_parameters', 'message' => 'Invalid ticket pagination']],
        ]);
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->json(403, [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ]);
        $client->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'field' => 'id',
                'value' => '9',
                'message' => "Couldn't find Ticket",
            ]],
        ]);
        $client->http->json(422, [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'body',
                'message' => 'Write a note within the message limit.',
            ]],
        ]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'use_conversation', 'message' => 'Use the conversation for this customer ticket.'],
            ],
        ]);

        try {
            $client->tickets->messages(7, ['page' => 0]);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('Invalid ticket pagination', $error->getMessage());
        }
        try {
            $client->tickets->addNote(8, email: 'ada@example.com', body: 'Note');
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->tickets->assign(7, assignee_id: 5);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $client->tickets->changeStatus(9, state: 'closed');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Ticket", $error->getMessage());
        }
        try {
            $client->tickets->addNote(8, teammate_id: 5, body: ' ');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Write a note within the message limit.', $error->getMessage());
        }
        try {
            $client->tickets->messages(10);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('use_conversation', $error->apiCode);
            self::assertSame('Use the conversation for this customer ticket.', $error->getMessage());
        }

        self::assertSame(6, $client->http->requestCount());
        $requests = $client->http->requests();
        $expected = [
            ['GET', $messagesUrl, null],
            ['POST', $noteUrl, $authBody],
            ['PATCH', $assignUrl, '{"assignee_id":5}'],
            ['PATCH', $statusUrl, '{"state":"closed"}'],
            ['POST', $noteUrl, $blankBody],
            ['GET', $customerUrl, null],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
        }
    }

    public function testTicketPrivateActivityRetries429OnWritesAndGetTransientFailures(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $messagesUrl = 'https://api.getgist.com/tickets/7/messages';
        $timeoutUrl = 'https://api.getgist.com/tickets/6/messages';
        $assignUrl = 'https://api.getgist.com/tickets/7/assign';
        $statusUrl = 'https://api.getgist.com/tickets/7/status';
        $notePayload = '{"teammate_id":5,"body":"Retry note"}';
        $note = array_merge($this->note(), ['id' => 21, 'body' => 'Retry note']);
        $retrying->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $retrying->http->json(200, ['messages' => [], 'pages' => (object) []]);
        $retrying->http->fail(TransportFailure::readTimeout(new RuntimeException('read timed out')));
        $retrying->http->json(200, ['messages' => [], 'pages' => (object) []]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['message' => $note]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => array_merge($this->ticket(), ['teammate_assigned_id' => 5])]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => array_merge($this->ticket(), ['state' => 'closed'])]);

        self::assertSame([], $retrying->tickets->messages(7)->toArray());
        self::assertSame([], $retrying->tickets->messages(6)->toArray());
        self::assertSame($note, $retrying->tickets->addNote(7, teammate_id: 5, body: 'Retry note'));
        self::assertSame(5, $retrying->tickets->assign(7, assignee_id: 5)['teammate_assigned_id']);
        self::assertSame('closed', $retrying->tickets->changeStatus(7, state: 'closed')['state']);

        self::assertSame(10, $retrying->http->requestCount());
        self::assertSame([0.5, 0.5, 1.0, 1.0, 1.0], $retrying->pauses);
        $requests = $retrying->http->requests();
        $expected = [
            ['GET', $messagesUrl, null],
            ['GET', $messagesUrl, null],
            ['GET', $timeoutUrl, null],
            ['GET', $timeoutUrl, null],
            ['POST', $messagesUrl, $notePayload],
            ['POST', $messagesUrl, $notePayload],
            ['PATCH', $assignUrl, '{"assignee_id":5}'],
            ['PATCH', $assignUrl, '{"assignee_id":5}'],
            ['PATCH', $statusUrl, '{"state":"closed"}'],
            ['PATCH', $statusUrl, '{"state":"closed"}'],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
        }
    }

    public function testTicketPrivateActivityNeverRetriesUncertainWrites(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $noteUrl = 'https://api.getgist.com/tickets/7/messages';
        $assignUrl = 'https://api.getgist.com/tickets/8/assign';
        $statusUrl = 'https://api.getgist.com/tickets/9/status';
        $cause = new RuntimeException('read timed out');
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $retrying->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $retrying->http->fail(TransportFailure::readTimeout($cause));

        try {
            $retrying->tickets->addNote(7, teammate_id: 5, body: 'Lost');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        try {
            $retrying->tickets->assign(8, assignee_id: 5);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $retrying->tickets->changeStatus(9, state: 'closed');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        self::assertSame(3, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $requests = $retrying->http->requests();
        self::assertSame('POST', $requests[0]->method);
        self::assertSame($noteUrl, $requests[0]->url);
        self::assertSame('{"teammate_id":5,"body":"Lost"}', $requests[0]->body);
        self::assertSame('PATCH', $requests[1]->method);
        self::assertSame($assignUrl, $requests[1]->url);
        self::assertSame('{"assignee_id":5}', $requests[1]->body);
        self::assertSame('PATCH', $requests[2]->method);
        self::assertSame($statusUrl, $requests[2]->url);
        self::assertSame('{"state":"closed"}', $requests[2]->body);
    }

    public function testRES_355_tickets_link_links_a_conversation_with_an_optional_actor_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/link';
        $linked = array_merge($this->ticket(), ['linked_conversation_id' => 42]);
        $body = '{"conversation_id":42,"from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $linked, 'extra' => 'ignored']);

        $result = $client->tickets->link(7, conversation_id: 42, from: ['type' => 'bot']);

        self::assertSame($linked, $result);
        self::assertSame(42, $result['linked_conversation_id']);
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_356_tickets_link_rejects_a_conversation_with_a_different_contact(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/link';
        $body = '{"conversation_id":43}';
        $errors = [['code' => 'other_contact', 'message' => 'Choose a conversation with the same contact.']];
        $client->http->json(422, ['errors' => $errors]);

        try {
            $client->tickets->link(7, conversation_id: 43);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('other_contact', $error->apiCode);
            self::assertSame('Choose a conversation with the same contact.', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_357_tickets_unlink_sends_conversation_id_and_optional_actor_in_the_delete_json_body_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/link';
        $unlinked = array_merge($this->ticket(), ['linked_conversation_id' => null]);
        $body = '{"conversation_id":42,"teammate_id":5}';
        $client->http->json(200, ['ticket' => $unlinked, 'extra' => 'ignored']);

        $result = $client->tickets->unlink(7, conversation_id: 42, teammate_id: 5);

        self::assertSame($unlinked, $result);
        self::assertNull($result['linked_conversation_id']);
        $request = $this->assertSingleRequest($client, 'DELETE', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
    }

    public function testRES_358_tickets_unlink_keeps_conversation_id_out_of_the_query_and_surfaces_the_shared_ticket_refusal(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/8/link';
        $sharedUrl = 'https://api.getgist.com/tickets/9/link';
        $unlinked = array_merge($this->ticket(), ['id' => 8, 'linked_conversation_id' => null]);
        $body = '{"conversation_id":42}';
        $client->http->json(200, ['ticket' => $unlinked]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'shared', 'message' => 'A shared ticket cannot be unlinked or moved.'],
            ],
        ]);

        $result = $client->tickets->unlink(8, conversation_id: 42);

        self::assertNull($result['linked_conversation_id']);
        try {
            $client->tickets->unlink(9, conversation_id: 42);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('shared', $error->apiCode);
            self::assertSame('A shared ticket cannot be unlinked or moved.', $error->getMessage());
        }

        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        foreach ([$url, $sharedUrl] as $index => $endpoint) {
            $request = $requests[$index];
            self::assertSame('DELETE', $request->method);
            self::assertSame($endpoint, $request->url);
            self::assertSame($body, $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('?', $request->url);
        }
    }

    public function testRES_359_tickets_share_shares_a_ticket_with_an_optional_actor_and_unwraps_the_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7/share';
        $shared = array_merge($this->ticket(), ['shared' => true]);
        $body = '{"from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $shared, 'extra' => 'ignored']);

        $result = $client->tickets->share(7, from: ['type' => 'bot']);

        self::assertSame($shared, $result);
        self::assertTrue($result['shared']);
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_360_tickets_share_allows_omitted_actor_attrs_and_surfaces_the_shared_ticket_refusal(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/8/share';
        $refusedUrl = 'https://api.getgist.com/tickets/7/share';
        $shared = array_merge($this->ticket(), ['id' => 8, 'shared' => true]);
        $client->http->json(200, ['ticket' => $shared]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'already_shared', 'message' => 'This conversation already shares a ticket.'],
            ],
        ]);

        $result = $client->tickets->share(8);

        self::assertSame($shared, $result);
        try {
            $client->tickets->share(7);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('already_shared', $error->apiCode);
            self::assertSame('This conversation already shares a ticket.', $error->getMessage());
        }

        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        foreach ([$url, $refusedUrl] as $index => $endpoint) {
            $request = $requests[$index];
            self::assertSame('POST', $request->method);
            self::assertSame($endpoint, $request->url);
            self::assertSame('{}', $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testRES_361_tickets_delete_sends_no_body_and_returns_the_deleted_ticket(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7';
        $deleted = array_merge($this->ticket(), ['id' => 7, 'title' => 'Deleted ticket']);
        $client->http->json(200, ['ticket' => $deleted, 'extra' => 'ignored']);

        $result = $client->tickets->delete(7);

        self::assertSame($deleted, $result);
        self::assertSame(7, $result['id']);
        $request = $this->assertSingleRequest($client, 'DELETE', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
        self::assertArrayNotHasKey('Content-Length', $request->headers);
    }

    public function testRES_362_tickets_delete_accepts_an_actor_body_and_never_replays_a_delete_after_a_lost_response(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/tickets/7';
        $deleted = array_merge($this->ticket(), ['id' => 7, 'title' => 'Deleted']);
        $payload = '{"from":{"type":"bot"}}';
        $client->http->json(200, ['ticket' => $deleted]);

        $result = $client->tickets->delete(7, from: ['type' => 'bot']);

        self::assertSame($deleted, $result);
        $request = $this->assertSingleRequest($client, 'DELETE', $url, $payload);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);

        $retrying = new TestClient(maxRetries: 2);
        $lostUrl = 'https://api.getgist.com/tickets/8';
        $cause = new RuntimeException('read timed out');
        $retrying->http->fail(TransportFailure::readTimeout($cause));

        try {
            $retrying->tickets->delete(8);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $lost = $retrying->http->lastRequest();
        self::assertSame('DELETE', $lost->method);
        self::assertSame($lostUrl, $lost->url);
        self::assertNull($lost->body);
        self::assertArrayNotHasKey('Content-Type', $lost->headers);
    }

    public function testTicketLinkShareAndDeleteRejectInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $ticketMessage = in_array($invalid, [null, '', ' '], true)
                ? 'ticket_id is required'
                : 'ticket_id is invalid';
            $this->assertInvalidArgument(
                fn () => $client->tickets->link($invalid, conversation_id: 42),
                $ticketMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->tickets->unlink($invalid, conversation_id: 42),
                $ticketMessage,
            );
            $this->assertInvalidArgument(fn () => $client->tickets->share($invalid), $ticketMessage);
            $idMessage = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->tickets->delete($invalid), $idMessage);
        }
        foreach ([
            fn () => $client->tickets->link(7, 'bad'),
            fn () => $client->tickets->unlink(7, 'bad'),
            fn () => $client->tickets->share(7, 'bad'),
            fn () => $client->tickets->delete(7, 'bad'),
        ] as $call) {
            try {
                $call();
                self::fail('Expected TypeError');
            } catch (TypeError $exception) {
                self::assertSame('attributes must be an associative array', $exception->getMessage());
            }
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testTicketLinkShareAndDeleteMapValidationAuthPermissionUnavailableAndCustomerRefusals(): void
    {
        $client = new TestClient();
        $unlinkUrl = 'https://api.getgist.com/tickets/7/link';
        $linkUrl = 'https://api.getgist.com/tickets/8/link';
        $shareUrl = 'https://api.getgist.com/tickets/9/share';
        $deleteUrl = 'https://api.getgist.com/tickets/10';
        $customerUrl = 'https://api.getgist.com/tickets/11/link';
        $client->http->json(400, [
            'errors' => [[
                'code' => 'invalid_parameters',
                'message' => 'Provide conversation_id in the JSON body.',
            ]],
        ]);
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->json(403, [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ]);
        $client->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'field' => 'id',
                'value' => '10',
                'message' => "Couldn't find Ticket",
            ]],
        ]);
        $client->http->json(422, [
            'errors' => [
                ['code' => 'use_conversation', 'message' => 'Use the conversation for this customer ticket.'],
            ],
        ]);

        try {
            $client->tickets->unlink(7, conversation_id: 42);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('Provide conversation_id in the JSON body.', $error->getMessage());
        }
        try {
            $client->tickets->link(8, conversation_id: 42);
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->tickets->share(9);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $client->tickets->delete(10);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Ticket", $error->getMessage());
        }
        try {
            $client->tickets->link(11, conversation_id: 43);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('use_conversation', $error->apiCode);
            self::assertSame('Use the conversation for this customer ticket.', $error->getMessage());
        }

        self::assertSame(5, $client->http->requestCount());
        $requests = $client->http->requests();
        $expected = [
            ['DELETE', $unlinkUrl, '{"conversation_id":42}', 'application/json'],
            ['POST', $linkUrl, '{"conversation_id":42}', 'application/json'],
            ['POST', $shareUrl, '{}', 'application/json'],
            ['DELETE', $deleteUrl, null, null],
            ['POST', $customerUrl, '{"conversation_id":43}', 'application/json'],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
            if ($expected[$index][3] === null) {
                self::assertArrayNotHasKey('Content-Type', $request->headers);
            } else {
                self::assertSame($expected[$index][3], $request->headers['Content-Type'] ?? null);
            }
        }
    }

    public function testTicketLinkShareAndDeleteSurfaceReadOnlyPermissionForEveryWrite(): void
    {
        $client = new TestClient('sk-gist-read-only');
        $urls = [
            'https://api.getgist.com/tickets/7/link',
            'https://api.getgist.com/tickets/8/link',
            'https://api.getgist.com/tickets/9/share',
            'https://api.getgist.com/tickets/10',
        ];
        foreach ($urls as $url) {
            $client->http->json(403, [
                'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
            ]);
        }

        $calls = [
            fn () => $client->tickets->link(7, conversation_id: 42),
            fn () => $client->tickets->unlink(8, conversation_id: 42),
            fn () => $client->tickets->share(9),
            fn () => $client->tickets->delete(10),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Expected PermissionError');
            } catch (PermissionError $error) {
                self::assertSame(403, $error->status);
                self::assertSame('action_forbidden', $error->apiCode);
                self::assertSame('This API key is read only', $error->getMessage());
            }
        }

        self::assertSame(4, $client->http->requestCount());
        $requests = $client->http->requests();
        $expected = [
            ['POST', $urls[0], '{"conversation_id":42}'],
            ['DELETE', $urls[1], '{"conversation_id":42}'],
            ['POST', $urls[2], '{}'],
            ['DELETE', $urls[3], null],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
            self::assertSame('Bearer sk-gist-read-only', $request->headers['Authorization'] ?? null);
        }
    }

    public function testTicketLinkShareAndDeleteRetry429OnWrites(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $linkUrl = 'https://api.getgist.com/tickets/7/link';
        $unlinkUrl = 'https://api.getgist.com/tickets/8/link';
        $shareUrl = 'https://api.getgist.com/tickets/9/share';
        $deleteUrl = 'https://api.getgist.com/tickets/10';
        $linked = array_merge($this->ticket(), ['linked_conversation_id' => 42]);
        $unlinked = array_merge($this->ticket(), ['id' => 8, 'linked_conversation_id' => null]);
        $shared = array_merge($this->ticket(), ['id' => 9, 'shared' => true]);
        $deleted = array_merge($this->ticket(), ['id' => 10, 'title' => 'Deleted']);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => $linked]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => $unlinked]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => $shared]);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['ticket' => $deleted]);

        self::assertSame($linked, $retrying->tickets->link(7, conversation_id: 42));
        self::assertSame($unlinked, $retrying->tickets->unlink(8, conversation_id: 42));
        self::assertSame($shared, $retrying->tickets->share(9));
        self::assertSame($deleted, $retrying->tickets->delete(10));

        self::assertSame(8, $retrying->http->requestCount());
        self::assertSame([1.0, 1.0, 1.0, 1.0], $retrying->pauses);
        $requests = $retrying->http->requests();
        $expected = [
            ['POST', $linkUrl, '{"conversation_id":42}'],
            ['POST', $linkUrl, '{"conversation_id":42}'],
            ['DELETE', $unlinkUrl, '{"conversation_id":42}'],
            ['DELETE', $unlinkUrl, '{"conversation_id":42}'],
            ['POST', $shareUrl, '{}'],
            ['POST', $shareUrl, '{}'],
            ['DELETE', $deleteUrl, null],
            ['DELETE', $deleteUrl, null],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
        }
    }

    public function testTicketLinkShareAndDeleteNeverRetryUncertainWrites(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $linkUrl = 'https://api.getgist.com/tickets/7/link';
        $unlinkUrl = 'https://api.getgist.com/tickets/8/link';
        $shareUrl = 'https://api.getgist.com/tickets/9/share';
        $deleteUrl = 'https://api.getgist.com/tickets/10';
        $cause = new RuntimeException('read timed out');
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $retrying->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $retrying->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);

        try {
            $retrying->tickets->link(7, conversation_id: 42);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        try {
            $retrying->tickets->unlink(8, conversation_id: 42);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $retrying->tickets->share(9);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        try {
            $retrying->tickets->delete(10);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }

        self::assertSame(4, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $requests = $retrying->http->requests();
        $expected = [
            ['POST', $linkUrl, '{"conversation_id":42}'],
            ['DELETE', $unlinkUrl, '{"conversation_id":42}'],
            ['POST', $shareUrl, '{}'],
            ['DELETE', $deleteUrl, null],
        ];
        foreach ($requests as $index => $request) {
            self::assertSame($expected[$index][0], $request->method);
            self::assertSame($expected[$index][1], $request->url);
            self::assertSame($expected[$index][2], $request->body);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function note(): array
    {
        return [
            'id' => 21,
            'ticket_id' => 7,
            'message_type' => 'note',
            'is_inbound' => false,
            'created_at' => 1735000200,
            'updated_at' => 1735000200,
            'channel' => 'api',
            'author' => ['type' => 'teammate', 'id' => 5, 'email' => 'ada@example.com'],
            'body' => 'Stock checked',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ticket(): array
    {
        return [
            'id' => 7,
            'number' => 42,
            'kind' => 'internal',
            'title' => 'Refund escalation',
            'description' => null,
            'ticket_type' => ['id' => 9, 'name' => 'Refund request', 'icon' => 'refund'],
            'ticket_state' => [
                'id' => 3,
                'category' => 'submitted',
                'team_label' => 'New',
                'customer_label' => 'Received',
            ],
            'fields' => [],
            'contact' => null,
            'company_id' => null,
            'team_assigned_id' => null,
            'teammate_assigned_id' => null,
            'open' => true,
            'state' => 'open',
            'snoozed_until' => null,
            'conversation_id' => null,
            'linked_conversation_id' => 42,
            'shared' => false,
            'created_by' => ['id' => 5, 'name' => 'Ada'],
            'created_at' => 1735000000,
            'updated_at' => 1735000100,
            'state_changed_at' => 1735000000,
            'first_resolved_at' => null,
            'last_resolved_at' => null,
            'url' => 'https://api.getgist.com/tickets/7',
        ];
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
