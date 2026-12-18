<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceCustomersTest extends TestCase
{
    public function testRES_156_ecommerce_customers_find_fetches_customer_and_unwraps_ecommerce_customer_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 2, 'email_address' => 'a@example.com']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 2, 'email_address' => 'a@example.com'],
            $client->ecommerce->customers->find(1, 2),
        );
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/customers/2', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_157_ecommerce_customers_find_percent_encodes_dots_and_at_sign_in_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['customer_id' => 'a.b@shop.com']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['customer_id' => 'a.b@shop.com'],
            $client->ecommerce->customers->find(1, 'a.b@shop.com'),
        );
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            '/ecommerce/stores/1/customers/a%2Eb%40shop%2Ecom',
            parse_url($http->lastRequest()->url, PHP_URL_PATH),
        );
    }

    public function testRES_158_ecommerce_customers_find_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $customers = $client->ecommerce->customers;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $customers->find($value, 2);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_159_ecommerce_customers_find_rejects_null_and_dot_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $customers = $client->ecommerce->customers;

        $cases = [
            [null, 'id is required'],
            ['.', 'id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $customers->find(1, $value);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_160_ecommerce_customers_find_percent_encodes_slashes_in_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 2]]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 2], $client->ecommerce->customers->find('s/1', 2));
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/customers/2',
            $http->lastRequest()->url,
        );
    }

    public function testRES_161_ecommerce_customers_find_percent_encodes_slashes_in_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 'c/2']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 'c/2'], $client->ecommerce->customers->find(1, 'c/2'));
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/1/customers/c%2F2',
            $http->lastRequest()->url,
        );
    }

    public function testRES_162_ecommerce_customers_create_posts_attributes_and_unwraps_ecommerce_customer_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_customer' => ['id' => 2, 'email_address' => 'a@example.com']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->customers->create(1, email_address: 'a@example.com');

        self::assertSame(['id' => 2, 'email_address' => 'a@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/customers', $request->url);
        self::assertSame('{"email_address":"a@example.com"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_163_ecommerce_customers_create_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $customers = $client->ecommerce->customers;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $customers->create($value, email_address: 'a@example.com');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_164_ecommerce_customers_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->customers->create(1, email_address: 'a@example.com');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_165_ecommerce_customers_update_patches_attributes_and_unwraps_ecommerce_customer_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 2, 'email_address' => 'b@example.com']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->customers->update(1, 2, email_address: 'b@example.com');

        self::assertSame(['id' => 2, 'email_address' => 'b@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/customers/2', $request->url);
        self::assertSame('{"email_address":"b@example.com"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_166_ecommerce_customers_update_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $customers = $client->ecommerce->customers;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $customers->update($storeId, $id, email_address: 'b@example.com');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_ecommerce_customers_find(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 4], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['missing marker']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 4], $client->ecommerce->customers->find(1, 'a.b@shop.com'));
        try {
            $client->ecommerce->customers->find(1, 2);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('missing marker', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_customers_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_customer' => ['id' => 2], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = [
            'customer_id' => 'c-1',
            'email_address' => 'a@example.com',
            'billing_address' => [],
            'shipping_address' => [],
        ];

        $result = $client->ecommerce->customers->create(1, $attrs, email_address: 'b@example.com');

        self::assertSame(['id' => 2], $result);
        self::assertSame(
            '{"customer_id":"c-1","email_address":"b@example.com","billing_address":{},"shipping_address":{}}',
            $http->lastRequest()->body,
        );
        self::assertSame([], $attrs['billing_address']);
        self::assertSame([], $attrs['shipping_address']);
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_ecommerce_customers_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_customer' => ['id' => 'c/2'], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 'c/2'],
            $client->ecommerce->customers->update('s/1', 'c/2', email_address: 'x@example.com'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/customers/c%2F2',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->customers->update(1, 2, email_address: 'x@example.com');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testNumericAddressKeysRemainObjectFields(): void
    {
        $client = new TestClient();
        foreach (['customers' => 'ecommerce_customer', 'orders' => 'ecommerce_order'] as $resource => $key) {
            $client->http->json(201, [$key => ['id' => 2]]);
            $client->ecommerce->{$resource}->create(1, billing_address: ['0' => 'line'], shipping_address: ['city' => null]);
            self::assertSame('{"billing_address":{"0":"line"},"shipping_address":{"city":null}}', $client->http->lastRequest()->body);
        }
    }

    public function testUpdateSendsEmptyAddressMapsAsObjects(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['ecommerce_customer' => ['id' => 2]]);
        $client->ecommerce->customers->update(1, 2, billing_address: [], shipping_address: []);
        self::assertSame('{"billing_address":{},"shipping_address":{}}', $client->http->lastRequest()->body);
    }
}
