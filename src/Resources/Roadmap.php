<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Roadmap extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/roadmap', $filters, 'roadmap');
    }

    public function find(mixed $postId): mixed
    {
        $id = $this->requireId($postId, 'post_id');

        return $this->httpGet($this->path('roadmap', $id), null, 'post');
    }
}
