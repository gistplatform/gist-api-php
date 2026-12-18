<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Resources\Ecommerce;
use Gist\Api\Resources\EcommerceCarts;
use Gist\Api\Resources\EcommerceCategories;
use Gist\Api\Resources\EcommerceCustomers;
use Gist\Api\Resources\EcommerceOrders;
use Gist\Api\Resources\EcommerceProducts;
use Gist\Api\Resources\EcommerceStores;
use Gist\Api\Resources\EcommerceVariants;
use Gist\Api\Tests\Support\TestClient;
use PHPUnit\Framework\TestCase;

final class EcommerceTest extends TestCase
{
    public function testCORE_022_ecommerce_namespace_exposes_its_seven_resources(): void
    {
        $client = new TestClient('super-secret-token');
        $ecommerce = $client->ecommerce;

        self::assertInstanceOf(Ecommerce::class, $ecommerce);
        self::assertSame($ecommerce, $client->ecommerce);

        $readers = [
            'stores' => EcommerceStores::class,
            'customers' => EcommerceCustomers::class,
            'orders' => EcommerceOrders::class,
            'products' => EcommerceProducts::class,
            'variants' => EcommerceVariants::class,
            'categories' => EcommerceCategories::class,
            'carts' => EcommerceCarts::class,
        ];
        foreach ($readers as $reader => $class) {
            self::assertTrue(isset($ecommerce->{$reader}));
            self::assertInstanceOf($class, $ecommerce->{$reader});
            self::assertSame($ecommerce->{$reader}, $ecommerce->{$reader});
        }

        $string = (string) $ecommerce;
        $dump = print_r($ecommerce, true);
        self::assertStringContainsString(Ecommerce::class, $string);
        self::assertStringNotContainsString('super-secret-token', $string);
        self::assertStringNotContainsString('super-secret-token', $dump);
        self::assertStringNotContainsString('Authorization', $dump);
        self::assertSame(0, $client->http->requestCount());
    }
}
