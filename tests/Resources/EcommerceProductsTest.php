<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceProductsTest extends TestCase
{
    public function testRES_173_ecommerce_products_find_fetches_product_and_unwraps_ecommerce_product_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product' => ['id' => 3, 'title' => 'Widget']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 3, 'title' => 'Widget'], $client->ecommerce->products->find(1, 3));
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/products/3', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_174_ecommerce_products_find_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $products = $client->ecommerce->products;

        $cases = [
            [null, 3, 'store_id is required'],
            ['.', 3, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $products->find($storeId, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_175_ecommerce_products_find_percent_encodes_slashes_in_store_id_and_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product' => ['id' => 'p/2']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 'p/2'], $client->ecommerce->products->find('s/1', 'p/2'));
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/products/p%2F2',
            $http->lastRequest()->url,
        );
    }

    public function testRES_176_ecommerce_products_create_posts_attributes_and_unwraps_ecommerce_product_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_product' => ['id' => 3, 'title' => 'Widget']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->products->create(1, title: 'Widget');

        self::assertSame(['id' => 3, 'title' => 'Widget'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/products', $request->url);
        self::assertSame('{"title":"Widget"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_177_ecommerce_products_create_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $products = $client->ecommerce->products;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $products->create($value, title: 'Widget');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_178_ecommerce_products_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->products->create(1, title: 'Widget');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_179_ecommerce_products_update_patches_attributes_and_unwraps_ecommerce_product_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product' => ['id' => 3, 'title' => 'Gadget']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->products->update(1, 3, title: 'Gadget');

        self::assertSame(['id' => 3, 'title' => 'Gadget'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/products/3', $request->url);
        self::assertSame('{"title":"Gadget"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_180_ecommerce_products_update_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $products = $client->ecommerce->products;

        $cases = [
            [null, 3, 'store_id is required'],
            ['.', 3, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $products->update($storeId, $id, title: 'Gadget');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_ecommerce_products_find(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product' => ['id' => 3], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['missing marker']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 3], $client->ecommerce->products->find('s.1', 'p.2'));
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2E1/products/p%2E2',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->products->find(1, 2);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('missing marker', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_products_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_product' => ['id' => 3], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['product_id' => 'p-1', 'title' => 'Widget', 'categories' => []];

        self::assertSame(
            ['id' => 3],
            $client->ecommerce->products->create(1, $attrs, title: 'Gadget'),
        );
        self::assertSame(
            '{"product_id":"p-1","title":"Gadget","categories":[]}',
            $http->lastRequest()->body,
        );
        self::assertSame(['product_id' => 'p-1', 'title' => 'Widget', 'categories' => []], $attrs);
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_ecommerce_products_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product' => ['id' => 3], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 3], $client->ecommerce->products->update(1, 3, title: 'Gadget'));
        try {
            $client->ecommerce->products->update(1, 3, title: 'Bad');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
        self::assertSame('{"title":"Gadget"}', $http->requests()[0]->body);
    }
}
