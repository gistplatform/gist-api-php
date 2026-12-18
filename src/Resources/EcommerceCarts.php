<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class EcommerceCarts extends ResourceBase
{
    public function create(mixed $storeId, mixed $customerId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $customer = $this->requireId($customerId, 'customer_id');

        return $this->httpPost(
            $this->path('ecommerce', 'stores', $store, 'customers', $customer, 'cart'),
            $this->attributes($attrs, $kwargs),
            'ecommerce_cart',
        );
    }

    public function delete(mixed $storeId, mixed $customerId): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $customer = $this->requireId($customerId, 'customer_id');

        return $this->httpDelete(
            $this->path('ecommerce', 'stores', $store, 'customers', $customer, 'cart'),
            null,
            null,
            'ecommerce_cart',
        );
    }
}
