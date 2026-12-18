<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Forms extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/forms', $params, 'forms');
    }

    public function find(mixed $id): mixed
    {
        $formId = $this->requireId($id);

        return $this->httpGet('/forms', ['form_id' => $formId], 'form');
    }

    /**
     * @param array<array-key, mixed> $params
     */
    public function submissions(mixed $id, array $params = []): Page
    {
        $formId = $this->requireId($id);

        return $this->listAt(
            $this->path('forms', $formId, 'submissions'),
            $params,
            'form_subscriptions',
        );
    }

    public function subscribe(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $formId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('fields', $body) && $body['fields'] === []) {
            $body['fields'] = (object) [];
        }

        return $this->httpPost($this->path('forms', $formId, 'subscribe'), $body, null);
    }
}
