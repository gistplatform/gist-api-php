<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceStoresTest extends TestCase
{
    public function testRES_148_ecommerce_stores_list_requests_stores_and_returns_a_list(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, [
            'ecommerce_stores' => [['id' => 1, 'name' => 'Shop']],
            'pages' => (object) [],
        ]);
        $client = new TestClient('tok', http: $http);

        $page = $client->ecommerce->stores->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Shop']], $page->toArray());
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_149_ecommerce_stores_find_fetches_store_and_unwraps_ecommerce_store_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_store' => ['id' => 1, 'name' => 'Shop']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 1, 'name' => 'Shop'], $client->ecommerce->stores->find(1));
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_150_ecommerce_stores_find_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $stores = $client->ecommerce->stores;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $stores->find($value);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_151_ecommerce_stores_find_percent_encodes_slashes_in_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_store' => ['id' => 's/1']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 's/1'], $client->ecommerce->stores->find('s/1'));
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/ecommerce/stores/s%2F1', $http->lastRequest()->url);
    }

    public function testRES_152_ecommerce_stores_create_posts_attributes_and_unwraps_ecommerce_store_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_store' => ['id' => 1, 'name' => 'Shop']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->stores->create(name: 'Shop');

        self::assertSame(['id' => 1, 'name' => 'Shop'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores', $request->url);
        self::assertSame('{"name":"Shop"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_153_ecommerce_stores_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->stores->create(name: 'Shop');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
        self::assertSame('{"name":"Shop"}', $http->lastRequest()->body);
    }

    public function testRES_154_ecommerce_stores_update_patches_attributes_and_unwraps_ecommerce_store_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_store' => ['id' => 1, 'name' => 'Renamed']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->stores->update(1, name: 'Renamed');

        self::assertSame(['id' => 1, 'name' => 'Renamed'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1', $request->url);
        self::assertSame('{"name":"Renamed"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_155_ecommerce_stores_update_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $stores = $client->ecommerce->stores;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $stores->update($value, name: 'x');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_ecommerce_stores_list(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $http->json(200, [
            'ecommerce_stores' => [['id' => 2]],
            'errors' => ['ignored'],
            'pages' => (object) [],
        ]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->stores->list();
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame([['id' => 2]], $client->ecommerce->stores->list()->toArray());
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_stores_find(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_store' => ['id' => 5], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['missing marker']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 5], $client->ecommerce->stores->find('s.1@x'));
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2E1%40x',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->stores->find(1);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('missing marker', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_stores_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_store' => ['id' => 7]]);
        $http->json(201, ['ecommerce_store' => ['id' => 8], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['name' => 'Original', 'domain' => 'shop.example'];

        self::assertSame(['id' => 7], $client->ecommerce->stores->create(
            $attrs,
            name: 'Override',
            currency_code: 'USD',
        ));
        self::assertSame(
            '{"name":"Override","domain":"shop.example","currency_code":"USD"}',
            $http->lastRequest()->body,
        );
        self::assertSame(['name' => 'Original', 'domain' => 'shop.example'], $attrs);
        self::assertSame(['id' => 8], $client->ecommerce->stores->create(name: 'Other'));
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_stores_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_store' => ['id' => 1, 'name' => 'B'], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $http->json(200, ['ecommerce_store' => ['id' => 's/1']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['name' => 'A'];

        self::assertSame(['id' => 1, 'name' => 'B'], $client->ecommerce->stores->update(1, $attrs, name: 'B'));
        self::assertSame('{"name":"B"}', $http->lastRequest()->body);
        self::assertSame(['name' => 'A'], $attrs);

        try {
            $client->ecommerce->stores->update(1, name: 'C');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(['id' => 's/1'], $client->ecommerce->stores->update('s/1', name: 'C'));
        self::assertSame('https://api.getgist.com/ecommerce/stores/s%2F1', $http->lastRequest()->url);
        self::assertSame(3, $http->requestCount());
    }
}
