<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class EcommerceProducts extends ResourceBase
{
    public function find(mixed $storeId, mixed $id): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $product = $this->requireId($id, 'id');

        return $this->httpGet(
            $this->path('ecommerce', 'stores', $store, 'products', $product),
            null,
            'ecommerce_product',
        );
    }

    public function create(mixed $storeId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');

        return $this->httpPost(
            $this->path('ecommerce', 'stores', $store, 'products'),
            $this->attributes($attrs, $kwargs),
            'ecommerce_product',
        );
    }

    public function update(mixed $storeId, mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $product = $this->requireId($id, 'id');

        return $this->httpPatch(
            $this->path('ecommerce', 'stores', $store, 'products', $product),
            $this->attributes($attrs, $kwargs),
            'ecommerce_product',
        );
    }
}
