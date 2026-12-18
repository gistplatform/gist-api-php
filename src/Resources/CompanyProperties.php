<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class CompanyProperties extends ResourceBase
{
    public function list(): Page
    {
        return $this->listAt($this->path('company_properties'), null, 'company_properties');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPost($this->path('company_properties'), $body, 'company_property');
    }
}
