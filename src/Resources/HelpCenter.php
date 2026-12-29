<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class HelpCenter extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function contents(array $filters = []): Page
    {
        return $this->listAt('/help_center/contents', $filters, 'items');
    }

    public function updateContents(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPatch('/help_center/contents', $body, null, 'success');
    }
}
