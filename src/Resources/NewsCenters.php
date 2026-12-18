<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class NewsCenters extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/news_centers', $filters, 'news_centers');
    }

    public function find(mixed $id): mixed
    {
        $newsCenterId = $this->requireId($id);

        return $this->httpGet($this->path('news_centers', $newsCenterId), null, 'news_center');
    }
}
