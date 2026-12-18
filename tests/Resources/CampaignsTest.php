<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CampaignsTest extends TestCase
{
    public function testRES_027_campaigns_list_passes_list_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'campaigns' => [['id' => 1, 'name' => 'Launch']],
            'pages' => (object) [],
        ]);

        $page = $client->campaigns->list(['page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Launch']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/campaigns?page=2', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_028_campaigns_find_fetches_by_id_and_unwraps_campaign_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['campaign' => ['id' => 9, 'name' => 'Launch']]);

        $result = $client->campaigns->find(9);

        self::assertSame(['id' => 9, 'name' => 'Launch'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/campaigns/9', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_029_campaigns_subscribe_posts_attributes_with_campaign_id_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 39, 'email' => 'a@x.com']);

        $result = $client->campaigns->subscribe(39, email: 'a@x.com');

        self::assertSame(['id' => 39, 'email' => 'a@x.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/campaigns', $request->url);
        self::assertSame('{"email":"a@x.com","id":39}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_030_campaigns_subscribe_forces_id_argument_over_caller_supplied_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 39, 'email' => 'a@x.com']);

        $attrs = ['email' => 'a@x.com', 'id' => 999];
        $result = $client->campaigns->subscribe(39, $attrs);

        self::assertSame(['id' => 39, 'email' => 'a@x.com'], $result);
        self::assertSame(['email' => 'a@x.com', 'id' => 999], $attrs);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/campaigns', $request->url);
        self::assertSame('{"email":"a@x.com","id":39}', $request->body);
    }

    public function testRES_031_campaigns_unsubscribe_posts_attributes_with_campaign_id_and_unsubscribed_true(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 3, 'email' => 'a@example.com', 'unsubscribed' => true]);

        $result = $client->campaigns->unsubscribe(3, email: 'a@example.com');

        self::assertSame(['id' => 3, 'email' => 'a@example.com', 'unsubscribed' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/campaigns', $request->url);
        self::assertSame('{"email":"a@example.com","id":3,"unsubscribed":true}', $request->body);
    }

    public function testRES_032_campaigns_unsubscribe_forces_id_and_unsubscribed_over_caller_values(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 3]);

        $attrs = ['email' => 'a@example.com', 'id' => 999, 'unsubscribed' => false];
        $result = $client->campaigns->unsubscribe(3, $attrs);

        self::assertSame(['id' => 3], $result);
        self::assertSame(['email' => 'a@example.com', 'id' => 999, 'unsubscribed' => false], $attrs);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/campaigns', $request->url);
        self::assertSame('{"email":"a@example.com","id":3,"unsubscribed":true}', $request->body);
    }

    public function testRES_033_campaigns_id_validation_rejects_null_and_blank_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'find null' => fn () => $client->campaigns->find(null),
            'find blank' => fn () => $client->campaigns->find(' '),
            'subscribe null' => fn () => $client->campaigns->subscribe(null, email: 'a@x.com'),
            'unsubscribe null' => fn () => $client->campaigns->unsubscribe(null, email: 'a@x.com'),
            'unsubscribe blank' => fn () => $client->campaigns->unsubscribe(' ', email: 'a@x.com'),
        ];

        foreach ($cases as $label => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage(), $label);
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_campaigns_subscribe_and_unsubscribe_return_whole_body_without_marker(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['x']]);
        $http->json(200, ['errors' => ['y']]);

        self::assertSame(['errors' => ['x']], $client->campaigns->subscribe(3, email: 'a@example.com'));
        self::assertSame(['errors' => ['y']], $client->campaigns->unsubscribe(3, email: 'a@example.com'));
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_campaigns_find_rejects_dot_ids_and_encodes_path_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach (['.', '..'] as $id) {
            try {
                $client->campaigns->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());

        $http->json(200, ['campaign' => ['id' => 'a/b c']]);
        self::assertSame(['id' => 'a/b c'], $client->campaigns->find('a/b c'));
        self::assertSame('https://api.getgist.com/campaigns/a%2Fb%20c', $http->lastRequest()->url);
    }

    public function testPositionalCampaignIdOverridesNamedWireId(): void
    {
        $client = new TestClient();
        foreach (['subscribe', 'unsubscribe'] as $method) {
            $client->http->json(200, ['ok' => true]);
            $client->campaigns->{$method}(5, id: 9, email: 'a@example.com');
            self::assertSame(5, json_decode($client->http->lastRequest()->body, true)['id']);
        }
    }
}
