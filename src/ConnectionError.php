<?php

declare(strict_types=1);

namespace Gist\Api;

use Gist\Api\Internal\Utf8;

class ConnectionError extends GistError
{
    public readonly ?\Throwable $cause;

    public function __construct(string $message = '', ?\Throwable $cause = null)
    {
        parent::__construct(Utf8::scrub($message), 0, $cause);
        $this->cause = $cause;
    }
}
