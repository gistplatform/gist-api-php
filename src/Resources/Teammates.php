<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Teammates extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/teammates', $filters, 'teammates');
    }

    public function find(mixed $id): mixed
    {
        $teammateId = $this->requireId($id);

        return $this->httpGet($this->path('teammates', $teammateId), null, 'teammate');
    }

    public function findBy(mixed $email = null): mixed
    {
        $value = $this->requireNotBlank('email', $email);

        if (!is_string($value)) {
            throw new \TypeError('email must be a string');
        }

        return $this->httpGet('/teammates', ['email' => $value], 'teammate');
    }
}
