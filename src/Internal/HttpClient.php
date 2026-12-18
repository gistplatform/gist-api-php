<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

interface HttpClient
{
    public function send(HttpRequest $request): HttpResponse;
}
