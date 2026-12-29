<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\AuthenticationError;
use Gist\Api\BadRequestError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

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
