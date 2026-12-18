<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use InvalidArgumentException;
use SplFileInfo;
use TypeError;

final class Assets extends ResourceBase
{
    public function upload(mixed $file, mixed $filename = null, mixed $contentType = null): mixed
    {
        if ($filename !== null && !is_string($filename)) {
            throw new TypeError('filename must be a string');
        }
        if ($contentType !== null && !is_string($contentType)) {
            throw new TypeError('content_type must be a string');
        }

        [$contents, $defaultFilename] = $this->readContents($file);
        $name = str_replace(["\r", "\n"], '', $filename ?? $defaultFilename);
        $name = str_replace(['"', '\\'], ['%22', '%5C'], $name);
        $type = str_replace(["\r", "\n"], '', $contentType ?? 'application/octet-stream');
        $boundary = $this->generateBoundary();
        $body = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"file\"; filename=\"{$name}\"\r\n"
            . "Content-Type: {$type}\r\n\r\n"
            . $contents
            . "\r\n--{$boundary}--\r\n";

        return $this->httpPostRaw(
            '/assets',
            $body,
            'multipart/form-data; boundary=' . $boundary,
            'asset',
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function readContents(mixed $file): array
    {
        if (is_string($file) || $file instanceof SplFileInfo) {
            $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                throw new InvalidArgumentException('file must be readable');
            }
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                throw new InvalidArgumentException('file must be readable');
            }
            try {
                $contents = stream_get_contents($handle);
            } finally {
                fclose($handle);
            }
            if ($contents === false) {
                throw new InvalidArgumentException('file must be readable');
            }
            $name = basename($path);

            return [$contents, $name === '' ? 'upload' : $name];
        }

        if (is_resource($file) && get_resource_type($file) === 'stream') {
            $meta = stream_get_meta_data($file);
            $mode = $meta['mode'];
            if (!str_contains($mode, 'r') && !str_contains($mode, '+')) {
                throw new InvalidArgumentException('file must be readable');
            }
            $contents = stream_get_contents($file);
            if ($contents === false) {
                throw new InvalidArgumentException('file must be readable');
            }
            $uri = $meta['uri'] ?? null;
            $name = '';
            if (is_string($uri) && $uri !== '' && preg_match('~^[A-Za-z][A-Za-z0-9+.-]*://~', $uri) !== 1) {
                $name = basename($uri);
            }

            return [$contents, $name === '' ? 'upload' : $name];
        }

        throw new InvalidArgumentException('file must be an IO or a path');
    }

    private function generateBoundary(): string
    {
        return 'GistAPI-' . bin2hex(random_bytes(16));
    }
}
