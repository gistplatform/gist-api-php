<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class SubscriptionTypes extends ResourceBase
{
    public function list(): Page
    {
        return $this->listAt('/subscription_types', null, 'subscription_types');
    }

    public function find(mixed $id): mixed
    {
        $subscriptionTypeId = $this->requireId($id);

        return $this->httpGet(
            $this->path('subscription_types', $subscriptionTypeId),
            null,
            'subscription_type',
        );
    }

    public function subscribe(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $subscriptionTypeId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);
        unset($body['subscribed_status']);
        $body = $this->forced($body, ['subscribed_status' => true]);

        return $this->httpPost($this->path('subscription_types', $subscriptionTypeId), $body, null);
    }

    public function unsubscribe(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $subscriptionTypeId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);
        unset($body['subscribed_status']);
        $body = $this->forced($body, ['subscribed_status' => false]);

        return $this->httpPost($this->path('subscription_types', $subscriptionTypeId), $body, null);
    }
}
