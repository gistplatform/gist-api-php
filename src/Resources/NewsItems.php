<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;
use InvalidArgumentException;

final class NewsItems extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(mixed $newsCenterId, array $filters = []): Page
    {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');

        return $this->listAt(
            $this->path('news_centers', $centerId, 'news_items'),
            $filters,
            'news_items',
        );
    }

    public function find(mixed $newsCenterId, mixed $id): mixed
    {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');
        $itemId = $this->requireId($id);

        return $this->httpGet(
            $this->path('news_centers', $centerId, 'news_items', $itemId),
            null,
            'news_item',
        );
    }

    public function create(mixed $newsCenterId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPost(
            $this->path('news_centers', $centerId, 'news_items'),
            $body,
            'news_item',
        );
    }

    public function update(
        mixed $newsCenterId,
        mixed $id,
        mixed $attrs = null,
        mixed ...$kwargs,
    ): mixed {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');
        $itemId = $this->requireId($id);
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPatch(
            $this->path('news_centers', $centerId, 'news_items', $itemId),
            $body,
            'news_item',
        );
    }

    public function delete(mixed $newsCenterId, mixed $id): mixed
    {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');
        $itemId = $this->requireId($id);

        return $this->httpDelete(
            $this->path('news_centers', $centerId, 'news_items', $itemId),
            null,
            null,
            null,
            'message',
        );
    }

    public function shippingPreview(mixed $newsCenterId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $centerId = $this->requireId($newsCenterId, 'news_center_id');
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('shipping_review', $body)) {
            throw new InvalidArgumentException('shipping_review is not accepted');
        }

        return $this->httpPost(
            $this->path('news_centers', $centerId, 'news_items', 'shipping_preview'),
            $body,
            'preview',
        );
    }
}
