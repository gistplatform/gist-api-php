<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Collections extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/collections', $filters, 'collections');
    }

    public function find(mixed $id): mixed
    {
        $collectionId = $this->requireId($id);

        return $this->httpGet($this->path('collections', $collectionId), null, 'collection');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPost('/collections', $body, 'collection');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $collectionId = $this->requireId($id);
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('collections', $collectionId), $body, 'collection');
    }

    public function delete(mixed $id): mixed
    {
        $collectionId = $this->requireId($id);

        return $this->httpDelete($this->path('collections', $collectionId), null, null, null, 'message');
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function contents(mixed $collectionId, array $filters = []): Page
    {
        return $this->listAt($this->contentsPath($collectionId), $filters, 'items');
    }

    public function updateContents(mixed $collectionId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $path = $this->contentsPath($collectionId);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPatch($path, $body, null, 'success');
    }

    private function contentsPath(mixed $collectionId): string
    {
        $id = $this->requireId($collectionId, 'collection_id');

        return $this->path('collections', $id, 'contents');
    }
}
