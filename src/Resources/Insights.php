<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Insights extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/insights', $filters, 'insights');
    }

    public function find(mixed $id): mixed
    {
        $insightId = $this->requireId($id);

        return $this->httpGet($this->path('insights', $insightId), null, 'insight');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost('/insights', $this->attributes($attrs, $kwargs), 'insight');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $insightId = $this->requireId($id);

        return $this->httpPatch($this->path('insights', $insightId), $this->attributes($attrs, $kwargs), 'insight');
    }

    public function extract(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost('/insights/extractions', $this->attributes($attrs, $kwargs), 'extraction');
    }

    public function extraction(mixed $requestId): mixed
    {
        $id = $this->requireId($requestId, 'request_id');

        return $this->httpGet($this->path('insights', 'extractions', $id), null, 'extraction');
    }
}
