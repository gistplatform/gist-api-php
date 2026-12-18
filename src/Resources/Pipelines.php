<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Pipelines extends ResourceBase
{
    public function list(): Page
    {
        return $this->listAt($this->path('pipelines'), null, 'pipelines');
    }

    public function find(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpGet($this->path('pipelines', $id), null, 'pipeline');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->pipelineAttributes($attrs, $kwargs);

        return $this->httpPost($this->path('pipelines'), $body, 'pipeline');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($id);
        $body = $this->pipelineAttributes($attrs, $kwargs);

        return $this->httpPatch($this->path('pipelines', $id), $body, 'pipeline');
    }

    public function delete(mixed $id): mixed
    {
        $id = $this->requireId($id);

        return $this->httpDelete($this->path('pipelines', $id), null, null, 'pipeline');
    }

    /**
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    private function pipelineAttributes(mixed $attrs, array $kwargs): array
    {
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('stages', $body) && is_array($body['stages'])) {
            $stages = [];
            foreach ($body['stages'] as $index => $stage) {
                $stages[$index] = is_array($stage) ? (object) $stage : $stage;
            }
            $body['stages'] = $stages;
        }

        return $body;
    }
}
