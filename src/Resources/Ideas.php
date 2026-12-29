<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Ideas extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/ideas', $filters, 'ideas');
    }

    public function find(mixed $id): mixed
    {
        $ideaId = $this->requireId($id);

        return $this->httpGet($this->path('ideas', $ideaId), null, 'idea');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost('/ideas', $this->attributes($attrs, $kwargs), 'idea');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $ideaId = $this->requireId($id);

        return $this->httpPatch($this->path('ideas', $ideaId), $this->attributes($attrs, $kwargs), 'idea');
    }

    public function statusPreview(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $ideaId = $this->requireId($id);

        return $this->httpPost(
            $this->path('ideas', $ideaId, 'status_preview'),
            $this->attributes($attrs, $kwargs),
            'preview',
        );
    }

    public function changeStatus(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $ideaId = $this->requireId($id);

        return $this->httpPost(
            $this->path('ideas', $ideaId, 'change_status'),
            $this->attributes($attrs, $kwargs),
            'idea',
        );
    }
}
