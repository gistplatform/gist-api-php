<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceCartsTest extends TestCase
{
    public function testRES_197_ecommerce_carts_create_posts_attributes_and_unwraps_ecommerce_cart_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, [
            'ecommerce_cart' => [
                'customer_id' => 2,
                'line_items' => [['sku' => 'SKU-1', 'quantity' => 1]],
            ],
        ]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->carts->create(
            1,
            2,
            line_items: [['sku' => 'SKU-1', 'quantity' => 1]],
        );

        self::assertSame(
            ['customer_id' => 2, 'line_items' => [['sku' => 'SKU-1', 'quantity' => 1]]],
            $result,
        );
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/customers/2/cart', $request->url);
        self::assertSame('{"line_items":[{"sku":"SKU-1","quantity":1}]}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_198_ecommerce_carts_create_rejects_null_and_dot_store_id_or_customer_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $carts = $client->ecommerce->carts;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'customer_id is required'],
            [1, '.', 'customer_id is invalid'],
        ];
        foreach ($cases as [$storeId, $customerId, $message]) {
            try {
                $carts->create($storeId, $customerId, line_items: []);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_199_ecommerce_carts_create_percent_encodes_slashes_in_store_id_and_customer_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_cart' => ['customer_id' => 'c/2']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->carts->create('s/1', 'c/2', line_items: []);

        self::assertSame(['customer_id' => 'c/2'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/customers/c%2F2/cart',
            $request->url,
        );
        self::assertSame('{"line_items":[]}', $request->body);
    }

    public function testRES_200_ecommerce_carts_delete_deletes_customer_cart_and_unwraps_ecommerce_cart_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_cart' => ['customer_id' => 2, 'deleted' => true]]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->carts->delete(1, 2);

        self::assertSame(['customer_id' => 2, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/customers/2/cart', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_201_ecommerce_carts_delete_rejects_null_and_dot_store_id_or_customer_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $carts = $client->ecommerce->carts;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'customer_id is required'],
            [1, '.', 'customer_id is invalid'],
        ];
        foreach ($cases as [$storeId, $customerId, $message]) {
            try {
                $carts->delete($storeId, $customerId);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_202_ecommerce_carts_delete_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->carts->delete(1, 2);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('DELETE', $http->lastRequest()->method);
        self::assertNull($http->lastRequest()->body);
    }

    public function testOP_ecommerce_carts_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_cart' => ['customer_id' => 2], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad cart']]);
        $client = new TestClient('tok', http: $http);
        $attrs = [
            'line_items' => [['product_id' => 'p-1', 'quantity' => 1, 'price' => 9.5]],
            'order_total' => 9.5,
        ];

        self::assertSame(
            ['customer_id' => 2],
            $client->ecommerce->carts->create(1, 2, $attrs, order_total: 10),
        );
        self::assertSame(
            '{"line_items":[{"product_id":"p-1","quantity":1,"price":9.5}],"order_total":10}',
            $http->lastRequest()->body,
        );
        self::assertSame(9.5, $attrs['order_total']);
        try {
            $client->ecommerce->carts->create(1, 2, line_items: []);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad cart', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_carts_delete(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, [
            'ecommerce_cart' => ['customer_id' => 'c/2', 'deleted' => true],
            'errors' => ['ignored'],
        ]);
        $http->json(200, ['errors' => ['nope']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['customer_id' => 'c/2', 'deleted' => true],
            $client->ecommerce->carts->delete('s/1', 'c/2'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/customers/c%2F2/cart',
            $http->lastRequest()->url,
        );
        self::assertNull($http->lastRequest()->body);
        self::assertArrayNotHasKey('Content-Type', $http->lastRequest()->headers);
        try {
            $client->ecommerce->carts->delete(1, 2);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('nope', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }
}
