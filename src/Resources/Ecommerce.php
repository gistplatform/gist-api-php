<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class Ecommerce extends ResourceBase
{
    /** @var list<string> */
    private const READERS = [
        'stores',
        'customers',
        'orders',
        'products',
        'variants',
        'categories',
        'carts',
    ];

    /** @var array<string, object> */
    private array $resources = [];

    public function __get(string $name): mixed
    {
        if (array_key_exists($name, $this->resources)) {
            return $this->resources[$name];
        }

        $resource = match ($name) {
            'stores' => new EcommerceStores($this->transport),
            'customers' => new EcommerceCustomers($this->transport),
            'orders' => new EcommerceOrders($this->transport),
            'products' => new EcommerceProducts($this->transport),
            'variants' => new EcommerceVariants($this->transport),
            'categories' => new EcommerceCategories($this->transport),
            'carts' => new EcommerceCarts($this->transport),
            default => throw new \Error('Undefined property: ' . self::class . '::$' . $name),
        };
        $this->resources[$name] = $resource;

        return $resource;
    }

    public function __set(string $name, mixed $value): void
    {
        throw new \Error('Cannot write property ' . self::class . '::$' . $name);
    }

    public function __isset(string $name): bool
    {
        return in_array($name, self::READERS, true);
    }
}
