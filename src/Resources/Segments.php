<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Segments extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/segments', $params, 'segments');
    }

    /**
     * @param array<array-key, mixed> $params
     */
    public function find(mixed $id, array $params = []): mixed
    {
        $segmentId = $this->requireId($id);

        return $this->httpGet($this->path('segments', $segmentId), $params, 'segment');
    }
}
