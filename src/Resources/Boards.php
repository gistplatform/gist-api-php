<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Boards extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/boards', $filters, 'boards');
    }

    public function find(mixed $id): mixed
    {
        $boardId = $this->requireId($id);

        return $this->httpGet($this->path('boards', $boardId), null, 'board');
    }
}
