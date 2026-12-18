<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class EcommerceOrders extends ResourceBase
{
    public function create(mixed $storeId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $body = $this->normalizeAddressMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost(
            $this->path('ecommerce', 'stores', $store, 'orders'),
            $body,
            'ecommerce_order',
        );
    }

    public function update(mixed $storeId, mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');
        $order = $this->requireId($id, 'id');
        $body = $this->normalizeAddressMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch(
            $this->path('ecommerce', 'stores', $store, 'orders', $order),
            $body,
            'ecommerce_order',
        );
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function normalizeAddressMaps(array $body): array
    {
        foreach (['billing_address', 'shipping_address'] as $field) {
            if (array_key_exists($field, $body) && $body[$field] === []) {
                $body[$field] = (object) [];
            }
        }

        return $body;
    }
}
