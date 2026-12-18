<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    public function testRES_203_events_list_requests_query_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'events' => [['id' => 1, 'name' => 'signup']],
            'pages' => (object) [],
        ]);

        $page = $client->events->list(['event_type' => 'all', 'page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'signup']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/events?event_type=all&page=2', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_204_events_list_adds_no_default_event_type(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['events' => [], 'pages' => (object) []]);

        $page = $client->events->list();

        self::assertSame([], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/events', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_205_events_track_posts_attributes_and_unwraps_event_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['event' => ['id' => 8, 'event_name' => 'signup']]);

        $result = $client->events->track(event_name: 'signup', contact_id: 5);

        self::assertSame(['id' => 8, 'event_name' => 'signup'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/events', $request->url);
        self::assertSame('{"event_name":"signup","contact_id":5}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testOP_events_list_forwards_filters_and_omits_null_query_values(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['events' => [], 'pages' => (object) []]);

        $client->events->list([
            'event_type' => 'custom',
            'page' => 2,
            'per_page' => 10,
            'order' => 'asc',
            'order_by' => 'updated_at',
            'skip' => null,
        ]);

        self::assertSame(
            'https://api.getgist.com/events?event_type=custom&page=2&per_page=10&order=asc&order_by=updated_at',
            $http->lastRequest()->url,
        );
    }

    public function testOP_events_track_accepts_positional_map_casts_empty_properties_and_preserves_callers(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['event' => ['id' => 9]]);
        $attrs = [
            'event_name' => 'signup',
            'properties' => [],
            'occurred_at' => null,
            'unknown' => 'kept',
        ];

        $result = $client->events->track($attrs);

        self::assertSame(['id' => 9], $result);
        self::assertSame('{"event_name":"signup","properties":{},"occurred_at":null,"unknown":"kept"}', $http->lastRequest()->body);
        self::assertSame([], $attrs['properties']);
    }

    public function testOP_events_track_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->events->track(['event_name' => 'signup']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
    }
}
