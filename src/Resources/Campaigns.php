<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Campaigns extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/campaigns', $params, 'campaigns');
    }

    public function find(mixed $id): mixed
    {
        $campaignId = $this->requireId($id);

        return $this->httpGet($this->path('campaigns', $campaignId), null, 'campaign');
    }

    public function subscribe(mixed $campaignId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $this->requireId($campaignId);
        $body = $this->attributes($attrs, $kwargs);
        unset($body['id']);
        $body = $this->forced($body, ['id' => $campaignId]);

        return $this->httpPost('/campaigns', $body, null);
    }

    public function unsubscribe(mixed $campaignId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $this->requireId($campaignId);
        $body = $this->attributes($attrs, $kwargs);
        unset($body['id'], $body['unsubscribed']);
        $body = $this->forced($body, [
            'id' => $campaignId,
            'unsubscribed' => true,
        ]);

        return $this->httpPost('/campaigns', $body, null);
    }
}
