<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceOrdersTest extends TestCase
{
    public function testRES_167_ecommerce_orders_create_posts_attributes_and_unwraps_ecommerce_order_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_order' => ['id' => 10, 'number' => '1001']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->orders->create(1, number: '1001');

        self::assertSame(['id' => 10, 'number' => '1001'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/orders', $request->url);
        self::assertSame('{"number":"1001"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_168_ecommerce_orders_create_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $orders = $client->ecommerce->orders;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $orders->create($value, number: '1001');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_169_ecommerce_orders_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->orders->create(1, number: '1001');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_170_ecommerce_orders_update_patches_attributes_and_unwraps_ecommerce_order_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_order' => ['id' => 10, 'status' => 'shipped']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->orders->update(1, 10, status: 'shipped');

        self::assertSame(['id' => 10, 'status' => 'shipped'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/orders/10', $request->url);
        self::assertSame('{"status":"shipped"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_171_ecommerce_orders_update_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $orders = $client->ecommerce->orders;

        $cases = [
            [null, 10, 'store_id is required'],
            ['.', 10, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $orders->update($storeId, $id, status: 'shipped');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_172_ecommerce_orders_update_percent_encodes_slashes_in_store_id_and_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_order' => ['id' => 'o/2', 'status' => 'shipped']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->orders->update('s/1', 'o/2', status: 'shipped');

        self::assertSame(['id' => 'o/2', 'status' => 'shipped'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/orders/o%2F2',
            $request->url,
        );
        self::assertSame('{"status":"shipped"}', $request->body);
    }

    public function testOP_ecommerce_orders_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_order' => ['id' => 10]]);
        $http->json(201, ['ecommerce_order' => ['id' => 11], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['order_id' => '1001', 'billing_address' => [], 'shipping_address' => []];

        self::assertSame(['id' => 10], $client->ecommerce->orders->create(1, $attrs, order_id: '1002'));
        self::assertSame(
            '{"order_id":"1002","billing_address":{},"shipping_address":{}}',
            $http->lastRequest()->body,
        );
        self::assertSame([], $attrs['billing_address']);
        self::assertSame([], $attrs['shipping_address']);
        self::assertSame(['id' => 11], $client->ecommerce->orders->create(1, order_id: '1003'));
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_orders_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_order' => ['id' => 10], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 10], $client->ecommerce->orders->update(1, 10, status: 'shipped'));
        try {
            $client->ecommerce->orders->update(1, 10, status: 'bad');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
        self::assertSame('PATCH', $http->lastRequest()->method);
    }
}
