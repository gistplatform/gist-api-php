<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TicketTypesTest extends TestCase
{
    public function testRES_329_ticket_types_list_requests_active_ticket_types_and_returns_a_single_page_list(): void
    {
        $client = new TestClient();
        $type = $this->ticketType();
        $client->http->json(200, ['ticket_types' => [$type]]);

        $page = $client->ticketTypes->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$type], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ticket_types',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_330_ticket_types_list_selects_archived_ticket_types_only_with_archived_true(): void
    {
        $client = new TestClient();
        $activeType = $this->ticketType();
        $archivedType = array_merge($activeType, ['id' => 8, 'name' => 'Old refunds']);
        $client->http->json(200, ['ticket_types' => [$activeType]]);
        $client->http->json(200, ['ticket_types' => [$archivedType]]);

        $active = $client->ticketTypes->list();
        $archived = $client->ticketTypes->list(['archived' => true]);

        self::assertInstanceOf(Page::class, $active);
        self::assertSame([$activeType], $active->toArray());
        self::assertSame([], $active->pages);
        self::assertFalse($active->hasNextPage());
        self::assertSame([$archivedType], $archived->toArray());
        self::assertSame([], $archived->pages);
        self::assertFalse($archived->hasNextPage());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ticket_types', $requests[0]->url);
        self::assertNull($requests[0]->body);
        self::assertSame('Bearer tok', $requests[0]->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $requests[0]->headers);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/ticket_types?archived=true', $requests[1]->url);
        self::assertNull($requests[1]->body);
        self::assertSame('Bearer tok', $requests[1]->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $requests[1]->headers);
    }

    public function testRES_331_ticket_types_find_fetches_a_ticket_type_and_unwraps_the_ticket_type_envelope(): void
    {
        $client = new TestClient();
        $type = $this->ticketType();
        $client->http->json(200, ['ticket_type' => $type, 'extra' => 'ignored']);

        $result = $client->ticketTypes->find(7);

        self::assertSame($type, $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ticket_types/7',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_332_ticket_types_find_finds_archived_only_with_archived_true_and_returns_404_by_default(): void
    {
        $client = new TestClient();
        $archivedType = array_merge($this->ticketType(), ['id' => 7, 'name' => 'Old refunds']);
        $errors = [[
            'code' => 'not_found',
            'field' => 'id',
            'value' => '7',
            'message' => "Couldn't find Ticket type",
        ]];
        $client->http->json(404, ['errors' => $errors]);
        $client->http->json(200, ['ticket_type' => $archivedType]);

        try {
            $client->ticketTypes->find(7);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Ticket type", $error->getMessage());
            self::assertSame($errors, $error->errors);
        }
        self::assertSame($archivedType, $client->ticketTypes->find(7, ['archived' => true]));
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ticket_types/7', $requests[0]->url);
        self::assertNull($requests[0]->body);
        self::assertSame('Bearer tok', $requests[0]->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $requests[0]->headers);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/ticket_types/7?archived=true', $requests[1]->url);
        self::assertNull($requests[1]->body);
        self::assertSame('Bearer tok', $requests[1]->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $requests[1]->headers);
    }

    public function testTicketTypesRejectInvalidIdsBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->ticketTypes->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->ticketTypes->find($invalid, ['archived' => true]),
                $message,
            );
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testTicketTypesPreserveFalseArchivedQueryValue(): void
    {
        $client = new TestClient();
        $type = $this->ticketType();
        $client->http->json(200, ['ticket_types' => [$type]]);
        $client->http->json(200, ['ticket_type' => $type]);

        self::assertSame([$type], $client->ticketTypes->list(['archived' => false])->toArray());
        self::assertSame($type, $client->ticketTypes->find(7, ['archived' => false]));
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('https://api.getgist.com/ticket_types?archived=false', $requests[0]->url);
        self::assertSame('https://api.getgist.com/ticket_types/7?archived=false', $requests[1]->url);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketType(): array
    {
        return [
            'id' => 7,
            'name' => 'Refund request',
            'description' => 'Customer refunds',
            'icon' => 'refund',
            'kind' => 'customer',
            'states' => [
                [
                    'id' => 3,
                    'category' => 'submitted',
                    'team_label' => 'New',
                    'customer_label' => 'Received',
                    'archived' => false,
                ],
            ],
            'fields' => [
                [
                    'id' => 11,
                    'name' => 'Order',
                    'format' => 'text',
                    'options' => [],
                    'required_for_team' => false,
                    'required_for_customer' => false,
                    'required_to_close' => false,
                    'visible_to_customer' => true,
                    'description' => null,
                    'condition' => null,
                ],
            ],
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
