<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class TicketStates extends ResourceBase
{
    public function list(): Page
    {
        return $this->listAt('/ticket_states', null, 'ticket_states');
    }
}
