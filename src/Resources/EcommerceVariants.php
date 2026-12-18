<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class EcommerceVariants extends ResourceBase
{
    public function find(mixed $storeId, mixed $productId, mixed $id): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $product = $this->requireId($productId, 'product_id');
        $variant = $this->requireId($id, 'id');

        return $this->httpGet(
            $this->path('ecommerce', 'stores', $store, 'products', $product, 'variants', $variant),
            null,
            'ecommerce_product_variant',
        );
    }

    public function create(mixed $storeId, mixed $productId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $product = $this->requireId($productId, 'product_id');

        return $this->httpPost(
            $this->path('ecommerce', 'stores', $store, 'products', $product, 'variants'),
            $this->attributes($attrs, $kwargs),
            'ecommerce_product_variant',
        );
    }

    public function update(
        mixed $storeId,
        mixed $productId,
        mixed $id,
        mixed $attrs = null,
        mixed ...$kwargs,
    ): mixed {
        $store = $this->requireId($storeId, 'store_id');
        $product = $this->requireId($productId, 'product_id');
        $variant = $this->requireId($id, 'id');

        return $this->httpPatch(
            $this->path('ecommerce', 'stores', $store, 'products', $product, 'variants', $variant),
            $this->attributes($attrs, $kwargs),
            'ecommerce_product_variant',
        );
    }
}
