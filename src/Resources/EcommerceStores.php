<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class EcommerceStores extends ResourceBase
{
    public function list(): Page
    {
        return $this->listAt('/ecommerce/stores', null, 'ecommerce_stores');
    }

    public function find(mixed $storeId): mixed
    {
        $store = $this->requireId($storeId, 'store_id');

        return $this->httpGet(
            $this->path('ecommerce', 'stores', $store),
            null,
            'ecommerce_store',
        );
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost(
            '/ecommerce/stores',
            $this->attributes($attrs, $kwargs),
            'ecommerce_store',
        );
    }

    public function update(mixed $storeId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $store = $this->requireId($storeId, 'store_id');

        return $this->httpPatch(
            $this->path('ecommerce', 'stores', $store),
            $this->attributes($attrs, $kwargs),
            'ecommerce_store',
        );
    }
}
