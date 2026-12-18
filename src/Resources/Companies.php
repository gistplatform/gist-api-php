<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Companies extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        $this->rejectLookupParams($params, ['external_id', 'domain'], 'companies.find_by');

        return $this->listAt($this->path('companies'), $params, 'companies');
    }

    public function find(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpGet($this->path('companies', $id), null, 'company');
    }

    public function findBy(mixed $externalId = null, mixed $domain = null): mixed
    {
        if ($domain !== null && !is_string($domain)) {
            throw new \TypeError('domain must be a string');
        }
        $query = $this->requireExactlyOne(
            ['external_id' => $externalId, 'domain' => $domain],
            ['external_id', 'domain'],
        );

        return $this->httpGet($this->path('companies'), $query, 'company');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->companyAttributes($attrs, $kwargs);

        return $this->httpPost($this->path('companies'), $body, 'company');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($id);
        $body = $this->companyAttributes($attrs, $kwargs);

        return $this->httpPatch($this->path('companies', $id), $body, 'company');
    }

    public function delete(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpDelete($this->path('companies', $id), null, null, 'company');
    }

    /**
     * @param array<array-key, mixed> $params
     */
    public function contacts(mixed $id, array $params = []): Page
    {
        $id = $this->requireId($id);

        return $this->listAt($this->path('companies', $id, 'contacts'), $params, 'contacts');
    }

    /**
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    private function companyAttributes(mixed $attrs, array $kwargs): array
    {
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('custom_properties', $body) && is_array($body['custom_properties'])) {
            $body['custom_properties'] = (object) $body['custom_properties'];
        }

        return $body;
    }
}
