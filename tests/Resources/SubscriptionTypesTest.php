<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SubscriptionTypesTest extends TestCase
{
    public function testRES_272_subscription_types_list_returns_subscription_types_as_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'subscription_types' => [['id' => 1, 'name' => 'Newsletter']],
            'pages' => (object) [],
        ]);

        $page = $client->subscriptionTypes->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Newsletter']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_273_subscription_types_find_fetches_by_id_and_unwraps_subscription_type_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['subscription_type' => ['id' => 5, 'name' => 'Newsletter']]);

        $result = $client->subscriptionTypes->find(5);

        self::assertSame(['id' => 5, 'name' => 'Newsletter'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_274_subscription_types_subscribe_posts_attributes_with_subscribed_status_true_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => true]);

        $result = $client->subscriptionTypes->subscribe(5, email: 'a@x.com');

        self::assertSame(['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
        self::assertSame('{"email":"a@x.com","subscribed_status":true}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_275_subscription_types_subscribe_sends_same_body_for_keyword_and_map_attributes(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $response = ['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => true];
        $http->json(200, $response);
        $http->json(200, $response);

        $keywordResult = $client->subscriptionTypes->subscribe(5, email: 'a@x.com');
        $mapResult = $client->subscriptionTypes->subscribe(5, ['email' => 'a@x.com']);

        self::assertSame($response, $keywordResult);
        self::assertSame($response, $mapResult);
        self::assertSame(2, $http->requestCount());
        foreach ($http->requests() as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
            self::assertSame('{"email":"a@x.com","subscribed_status":true}', $request->body);
        }
    }

    public function testRES_276_subscription_types_subscribe_forces_subscribed_status_true_over_caller_false(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => true]);

        $result = $client->subscriptionTypes->subscribe(5, email: 'a@x.com', subscribed_status: false);

        self::assertSame(['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
        self::assertSame('{"email":"a@x.com","subscribed_status":true}', $request->body);
    }

    public function testRES_277_subscription_types_unsubscribe_posts_attributes_with_subscribed_status_false_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => false]);

        $result = $client->subscriptionTypes->unsubscribe(5, email: 'a@x.com');

        self::assertSame(['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => false], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
        self::assertSame('{"email":"a@x.com","subscribed_status":false}', $request->body);
    }

    public function testRES_278_subscription_types_unsubscribe_forces_subscribed_status_false_over_caller_true(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => false]);
        $attrs = ['email' => 'a@x.com', 'subscribed_status' => true];

        $result = $client->subscriptionTypes->unsubscribe(5, $attrs);

        self::assertSame(['id' => 77, 'email' => 'a@x.com', 'subscribed_status' => false], $result);
        self::assertSame(['email' => 'a@x.com', 'subscribed_status' => true], $attrs);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/subscription_types/5', $request->url);
        self::assertSame('{"email":"a@x.com","subscribed_status":false}', $request->body);
    }

    public function testRES_279_subscription_types_id_validation_rejects_null_and_blank_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'find null' => fn () => $client->subscriptionTypes->find(null),
            'find blank' => fn () => $client->subscriptionTypes->find(' '),
            'subscribe null' => fn () => $client->subscriptionTypes->subscribe(null, email: 'a@x.com'),
            'unsubscribe null' => fn () => $client->subscriptionTypes->unsubscribe(null, email: 'a@x.com'),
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

    public function testOP_subscription_types_subscribe_and_unsubscribe_leave_http_200_errors_body_alone(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['x']]);
        $http->json(200, ['errors' => ['y']]);

        self::assertSame(['errors' => ['x']], $client->subscriptionTypes->subscribe(5, email: 'a@x.com'));
        self::assertSame(['errors' => ['y']], $client->subscriptionTypes->unsubscribe(5, email: 'a@x.com'));
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_subscription_types_find_rejects_dot_ids_and_encodes_path_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach (['.', '..'] as $id) {
            try {
                $client->subscriptionTypes->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());

        $http->json(200, ['subscription_type' => ['id' => 'a/b']]);
        self::assertSame(['id' => 'a/b'], $client->subscriptionTypes->find('a/b'));
        self::assertSame('https://api.getgist.com/subscription_types/a%2Fb', $http->lastRequest()->url);
    }
}
