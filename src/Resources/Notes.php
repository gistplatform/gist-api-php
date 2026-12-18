<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Internal\Transport;
use Gist\Api\Page;

final class Notes extends ResourceBase
{
    private readonly string $parent;

    public function __construct(Transport $transport, string $parent)
    {
        parent::__construct($transport);
        $this->parent = $parent;
    }

    /**
     * @param array<array-key, mixed> $params
     */
    public function list(mixed $parentId, array $params = []): Page
    {
        $parentId = $this->requireId($parentId, $this->parentIdName());

        return $this->listAt($this->path($this->parent, $parentId, 'notes'), $params, 'notes');
    }

    public function find(mixed $parentId, mixed $id): mixed
    {
        $parentId = $this->requireId($parentId, $this->parentIdName());
        $id = $this->requireId($id);

        return $this->httpGet($this->path($this->parent, $parentId, 'notes', $id), null, 'note');
    }

    public function create(mixed $parentId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $parentId = $this->requireId($parentId, $this->parentIdName());
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPost($this->path($this->parent, $parentId, 'notes'), $body, 'note');
    }

    public function update(mixed $parentId, mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $parentId = $this->requireId($parentId, $this->parentIdName());
        $id = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPatch($this->path($this->parent, $parentId, 'notes', $id), $body, 'note');
    }

    public function delete(mixed $parentId, mixed $id): mixed
    {
        $parentId = $this->requireId($parentId, $this->parentIdName());
        $id = $this->requireId($id);

        return $this->httpDelete($this->path($this->parent, $parentId, 'notes', $id), null, null, 'note');
    }

    private function parentIdName(): string
    {
        return $this->parent === 'companies' ? 'company_id' : 'contact_id';
    }
}
