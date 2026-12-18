<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceVariantsTest extends TestCase
{
    public function testRES_181_ecommerce_variants_find_fetches_variant_and_unwraps_ecommerce_product_variant_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product_variant' => ['id' => 3, 'sku' => 'SKU-1']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 3, 'sku' => 'SKU-1'],
            $client->ecommerce->variants->find(1, 2, 3),
        );
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/1/products/2/variants/3',
            $request->url,
        );
        self::assertNull($request->body);
    }

    public function testRES_182_ecommerce_variants_find_rejects_null_and_dot_store_id_product_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $variants = $client->ecommerce->variants;

        $cases = [
            [null, 2, 3, 'store_id is required'],
            ['.', 2, 3, 'store_id is invalid'],
            [1, null, 3, 'product_id is required'],
            [1, '.', 3, 'product_id is invalid'],
            [1, 2, null, 'id is required'],
            [1, 2, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $productId, $id, $message]) {
            try {
                $variants->find($storeId, $productId, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_183_ecommerce_variants_find_percent_encodes_slashes_in_all_three_ids(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product_variant' => ['id' => 'v/3']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 'v/3'],
            $client->ecommerce->variants->find('s/1', 'p/2', 'v/3'),
        );
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/products/p%2F2/variants/v%2F3',
            $http->lastRequest()->url,
        );
    }

    public function testRES_184_ecommerce_variants_create_posts_attributes_and_unwraps_ecommerce_product_variant_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_product_variant' => ['id' => 3, 'sku' => 'SKU-1']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->variants->create(1, 2, sku: 'SKU-1');

        self::assertSame(['id' => 3, 'sku' => 'SKU-1'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/1/products/2/variants',
            $request->url,
        );
        self::assertSame('{"sku":"SKU-1"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_185_ecommerce_variants_create_rejects_null_and_dot_store_id_or_product_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $variants = $client->ecommerce->variants;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'product_id is required'],
            [1, '.', 'product_id is invalid'],
        ];
        foreach ($cases as [$storeId, $productId, $message]) {
            try {
                $variants->create($storeId, $productId, sku: 'SKU-1');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_186_ecommerce_variants_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->variants->create(1, 2, sku: 'SKU-1');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_187_ecommerce_variants_update_patches_attributes_and_unwraps_ecommerce_product_variant_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product_variant' => ['id' => 3, 'price' => '19.99']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->variants->update(1, 2, 3, price: '19.99');

        self::assertSame(['id' => 3, 'price' => '19.99'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/1/products/2/variants/3',
            $request->url,
        );
        self::assertSame('{"price":"19.99"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_188_ecommerce_variants_update_rejects_null_and_dot_ids(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $variants = $client->ecommerce->variants;

        $cases = [
            [null, 2, 3, 'store_id is required'],
            ['.', 2, 3, 'store_id is invalid'],
            [1, null, 3, 'product_id is required'],
            [1, '.', 3, 'product_id is invalid'],
            [1, 2, null, 'id is required'],
            [1, 2, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $productId, $id, $message]) {
            try {
                $variants->update($storeId, $productId, $id, price: '19.99');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_ecommerce_variants_find(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product_variant' => ['id' => 5], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['missing marker']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 5], $client->ecommerce->variants->find(1, 2, 3));
        try {
            $client->ecommerce->variants->find(1, 2, 3);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('missing marker', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_variants_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_product_variant' => ['id' => 6], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['product_variant_id' => 'v-1', 'title' => 'Small', 'sku' => 'SKU-1'];

        self::assertSame(
            ['id' => 6],
            $client->ecommerce->variants->create('s/1', 'p/2', $attrs, title: 'Large'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/products/p%2F2/variants',
            $http->lastRequest()->url,
        );
        self::assertSame(
            '{"product_variant_id":"v-1","title":"Large","sku":"SKU-1"}',
            $http->lastRequest()->body,
        );
        self::assertSame(['product_variant_id' => 'v-1', 'title' => 'Small', 'sku' => 'SKU-1'], $attrs);
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_ecommerce_variants_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_product_variant' => ['id' => 'v/3'], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 'v/3'],
            $client->ecommerce->variants->update('s/1', 'p/2', 'v/3', price: '1.00'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/products/p%2F2/variants/v%2F3',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->variants->update(1, 2, 3, price: '1.00');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }
}
