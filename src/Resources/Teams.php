<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Teams extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/teams', $filters, 'teams');
    }

    public function find(mixed $id): mixed
    {
        $teamId = $this->requireId($id);

        return $this->httpGet($this->path('teams', $teamId), null, 'team');
    }
}
