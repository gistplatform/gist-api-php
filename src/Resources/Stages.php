<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Stages extends ResourceBase
{
    public function list(mixed $pipelineId): Page
    {
        $pipelineId = $this->requireId($pipelineId, 'pipeline_id');

        return $this->listAt($this->path('pipelines', $pipelineId, 'stages'), null, 'stages');
    }

    public function find(mixed $pipelineId, mixed $id): mixed
    {
        $pipelineId = $this->requireId($pipelineId, 'pipeline_id');
        $id = $this->requireId($id);

        return $this->httpGet($this->path('pipelines', $pipelineId, 'stages', $id), null, 'stage');
    }

    public function create(mixed $pipelineId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $pipelineId = $this->requireId($pipelineId, 'pipeline_id');
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPost($this->path('pipelines', $pipelineId, 'stages'), $body, 'stage');
    }

    public function update(mixed $pipelineId, mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $pipelineId = $this->requireId($pipelineId, 'pipeline_id');
        $id = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPatch($this->path('pipelines', $pipelineId, 'stages', $id), $body, 'stage');
    }

    public function delete(mixed $pipelineId, mixed $id): mixed
    {
        $pipelineId = $this->requireId($pipelineId, 'pipeline_id');
        $id = $this->requireId($id);

        return $this->httpDelete(
            $this->path('pipelines', $pipelineId, 'stages', $id),
            null,
            null,
            'stage',
        );
    }
}
