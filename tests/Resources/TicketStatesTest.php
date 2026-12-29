<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use PHPUnit\Framework\TestCase;

final class TicketStatesTest extends TestCase
{
    public function testRES_333_ticket_states_list_requests_ticket_states_and_returns_a_single_page_list(): void
    {
        $client = new TestClient();
        $state = $this->state();
        $client->http->json(200, ['ticket_states' => [$state]]);

        $page = $client->ticketStates->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$state], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ticket_states',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_334_ticket_states_list_includes_archived_states_and_never_exposes_a_next_page(): void
    {
        $client = new TestClient();
        $state = $this->state();
        $archivedState = array_merge($state, [
            'id' => 4,
            'category' => 'resolved',
            'team_label' => 'Done',
            'customer_label' => 'Finished',
            'archived' => true,
        ]);
        $client->http->json(200, ['ticket_states' => [$state, $archivedState]]);

        $page = $client->ticketStates->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$state, $archivedState], $page->toArray());
        self::assertTrue($page->toArray()[1]['archived']);
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ticket_states',
            null,
        );
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return [
            'id' => 3,
            'category' => 'submitted',
            'team_label' => 'New',
            'customer_label' => 'Received',
            'archived' => false,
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
}
