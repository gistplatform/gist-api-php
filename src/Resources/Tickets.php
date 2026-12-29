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

    /**
     * @param array<string, mixed> $params
     */
    public function search(mixed $filterQuery = null, array $params = []): Page
    {
        return $this->listAt(
            '/tickets/search',
            $params,
            'tickets',
            'POST',
            ['filter_query' => $filterQuery === null ? [] : $filterQuery],
        );
    }

    public function find(mixed $id): mixed
    {
        $ticketId = $this->requireId($id);

        return $this->httpGet($this->path('tickets', $ticketId), null, 'ticket');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost('/tickets', $body, 'ticket');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $ticketId = $this->requireId($id);
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('tickets', $ticketId), $body, 'ticket');
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function messages(mixed $ticketId, array $filters = []): Page
    {
        $id = $this->requireId($ticketId, 'ticket_id');

        return $this->listAt($this->path('tickets', $id, 'messages'), $filters, 'messages');
    }

    public function addNote(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost($this->path('tickets', $id, 'messages'), $body, 'message');
    }

    public function assign(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('tickets', $id, 'assign'), $body, 'ticket');
    }

    public function changeStatus(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('tickets', $id, 'status'), $body, 'ticket');
    }

    public function link(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost($this->path('tickets', $id, 'link'), $body, 'ticket');
    }

    public function unlink(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpDelete($this->path('tickets', $id, 'link'), null, $body, 'ticket');
    }

    public function share(mixed $ticketId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ticketId, 'ticket_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost($this->path('tickets', $id, 'share'), $body, 'ticket');
    }

    public function delete(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $ticketId = $this->requireId($id);
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpDelete(
            $this->path('tickets', $ticketId),
            null,
            $body === [] ? null : $body,
            'ticket',
        );
    }
}
