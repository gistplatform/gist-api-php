<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Tickets extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/tickets', $filters, 'tickets');
    }

    public function find(mixed $id): mixed
    {
        $ticketId = $this->requireId($id);

        return $this->httpGet($this->path('tickets', $ticketId), null, 'ticket');
    }
}
