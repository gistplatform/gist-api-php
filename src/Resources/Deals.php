<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Deals extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        $this->rejectLookupParams($params, ['external_id'], 'deals.find_by');

        return $this->listAt($this->path('deals'), $params, 'deals');
    }

    public function find(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpGet($this->path('deals', $id), null, 'deal');
    }

    public function findBy(mixed $externalId = null): mixed
    {
        $externalId = $this->requireNotBlank('external_id', $externalId);

        return $this->httpGet($this->path('deals'), ['external_id' => $externalId], 'deal');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->dealAttributes($attrs, $kwargs);

        return $this->httpPost($this->path('deals'), $body, 'deal');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($id);
        $body = $this->dealAttributes($attrs, $kwargs);

        return $this->httpPatch($this->path('deals', $id), $body, 'deal');
    }

    public function delete(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpDelete($this->path('deals', $id), null, null, 'deal');
    }

    /**
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    private function dealAttributes(mixed $attrs, array $kwargs): array
    {
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('custom_properties', $body) && is_array($body['custom_properties'])) {
            $body['custom_properties'] = (object) $body['custom_properties'];
        }

        return $body;
    }
}
