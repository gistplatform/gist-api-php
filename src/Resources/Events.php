<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Events extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/events', $params, 'events');
    }

    public function track(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('properties', $body) && $body['properties'] === []) {
            $body['properties'] = (object) [];
        }

        return $this->httpPost('/events', $body, 'event');
    }
}
