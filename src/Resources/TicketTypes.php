<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class TicketTypes extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/ticket_types', $filters, 'ticket_types');
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function find(mixed $id, array $filters = []): mixed
    {
        $ticketTypeId = $this->requireId($id);

        return $this->httpGet($this->path('ticket_types', $ticketTypeId), $filters, 'ticket_type');
    }
}
