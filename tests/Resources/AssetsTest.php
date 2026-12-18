<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AssetsTest extends TestCase
{
    public function testRES_015_assets_upload_uploads_a_path_using_its_basename_as_filename(): void
    {
        $path = sys_get_temp_dir() . '/avatar' . bin2hex(random_bytes(6)) . '.png';
        file_put_contents($path, 'abc');
        try {
            $client = new TestClient();
            $client->http->json(201, [
                'asset' => ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
            ]);

            $result = $client->assets->upload($path);

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
                $result,
            );
            [$request, $boundary, $body] = $this->assertUploadRequest($client);
            $expected = "--{$boundary}\r\n"
                . 'Content-Disposition: form-data; name="file"; filename="' . basename($path) . "\"\r\n"
                . "Content-Type: application/octet-stream\r\n\r\n"
                . "abc\r\n--{$boundary}--\r\n";
            self::assertSame($expected, $body);
            self::assertSame((string) strlen($expected), $request->headers['Content-Length'] ?? null);
        } finally {
            @unlink($path);
        }
    }

    public function testRES_016_assets_upload_accepts_a_path_object(): void
    {
        $path = sys_get_temp_dir() . '/avatar' . bin2hex(random_bytes(6)) . '.png';
        file_put_contents($path, 'abc');
        try {
            $client = new TestClient();
            $client->http->json(201, [
                'asset' => ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
            ]);

            $result = $client->assets->upload(new \SplFileInfo($path));

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
                $result,
            );
            [$request, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertStringContainsString(
                'Content-Disposition: form-data; name="file"; filename="' . basename($path) . "\"\r\n",
                $body,
            );
            self::assertStringContainsString("\r\n\r\nabc\r\n--{$boundary}--\r\n", $body);
        } finally {
            @unlink($path);
        }
    }

    public function testRES_017_assets_upload_uploads_from_binary_stream_with_default_filename(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'hello');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, [
                'asset' => ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 5],
            ]);

            $result = $client->assets->upload($stream);

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 5],
                $result,
            );
            [, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertStringContainsString(
                "Content-Disposition: form-data; name=\"file\"; filename=\"upload\"\r\n"
                    . "Content-Type: application/octet-stream\r\n\r\n",
                $body,
            );
            self::assertStringContainsString("\r\n\r\nhello\r\n--{$boundary}--\r\n", $body);
            self::assertTrue(is_resource($stream));
            self::assertSame(5, ftell($stream));
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_018_assets_upload_uploads_from_open_file_without_closing_or_rewinding(): void
    {
        $path = sys_get_temp_dir() . '/report' . bin2hex(random_bytes(6)) . '.txt';
        file_put_contents($path, 'abc');
        $handle = fopen($path, 'rb');
        self::assertIsResource($handle);
        try {
            $client = new TestClient();
            $client->http->json(201, [
                'asset' => ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
            ]);

            $result = $client->assets->upload($handle);

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
                $result,
            );
            [, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertStringContainsString(
                'Content-Disposition: form-data; name="file"; filename="' . basename($path) . "\"\r\n",
                $body,
            );
            self::assertStringContainsString("\r\n\r\nabc\r\n--{$boundary}--\r\n", $body);
            self::assertTrue(is_resource($handle));
            self::assertSame(3, ftell($handle));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($path);
        }
    }

    public function testRES_019_assets_upload_uses_explicit_filename_and_content_type(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'pdf-bytes');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, ['asset' => ['url' => 'https://cdn.getgist.com/a.png']]);

            $result = $client->assets->upload($stream, filename: 'report.pdf', contentType: 'application/pdf');

            self::assertSame(['url' => 'https://cdn.getgist.com/a.png'], $result);
            [, $boundary, $body] = $this->assertUploadRequest($client);
            $expected = "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"report.pdf\"\r\n"
                . "Content-Type: application/pdf\r\n\r\n"
                . "pdf-bytes\r\n--{$boundary}--\r\n";
            self::assertSame($expected, $body);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_020_assets_upload_removes_line_breaks_from_content_type(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'x');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, ['asset' => ['url' => 'https://cdn.getgist.com/a.png']]);

            $client->assets->upload($stream, filename: 'a.png', contentType: "image/png\r\nX-Injected: 1");

            [, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertStringContainsString("Content-Type: image/pngX-Injected: 1\r\n\r\nx\r\n", $body);
            self::assertStringNotContainsString("\r\nX-Injected", $body);
            self::assertStringNotContainsString("multipart/form-data; boundary={$boundary}\r\n", $body);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_021_assets_upload_sends_exact_binary_multipart_body_with_headers(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, "\xFF\x00\x01");
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, ['asset' => ['url' => 'https://cdn.getgist.com/bin']]);

            $client->assets->upload($stream, filename: 'bin.dat');

            [$request, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertMatchesRegularExpression('/^GistAPI-[0-9a-f]{32}$/', $boundary);
            $expected = "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"bin.dat\"\r\n"
                . "Content-Type: application/octet-stream\r\n\r\n"
                . "\xFF\x00\x01\r\n--{$boundary}--\r\n";
            self::assertSame($expected, $body);
            self::assertSame(
                'multipart/form-data; boundary=' . $boundary,
                $request->headers['Content-Type'] ?? null,
            );
            self::assertSame((string) strlen($expected), $request->headers['Content-Length'] ?? null);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_022_assets_upload_sanitises_quotes_newlines_and_backslashes_in_filename(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'data');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, ['asset' => ['url' => 'https://cdn.getgist.com/a.png']]);

            $client->assets->upload($stream, filename: "a\"b\nc\\d\r");

            [, $boundary, $body] = $this->assertUploadRequest($client);
            self::assertStringContainsString("filename=\"a%22bc%5Cd\"\r\n", $body);
            self::assertStringNotContainsString("a\"b", $body);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_023_assets_upload_rejects_non_io_non_path_value_before_io(): void
    {
        $client = new TestClient();

        try {
            $client->assets->upload(42);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('file must be an IO or a path', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_024_assets_upload_does_not_retry_a_503(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'abc');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);

            try {
                $client->assets->upload($stream);
                self::fail('Expected ServerError');
            } catch (ServerError $error) {
                self::assertSame('Unavailable', $error->getMessage());
                self::assertSame(503, $error->status);
            }

            self::assertSame(1, $client->http->requestCount());
            self::assertSame('POST', $client->http->lastRequest()->method);
            self::assertSame('https://api.getgist.com/assets', $client->http->lastRequest()->url);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_025_assets_upload_raises_on_http_200_errors_body(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'abc');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(200, ['errors' => ['x']]);

            try {
                $client->assets->upload($stream);
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame('x', $error->getMessage());
            }

            self::assertSame(1, $client->http->requestCount());
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testRES_026_assets_upload_returns_unwrapped_asset_object(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, 'abc');
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(201, [
                'asset' => [
                    'url' => 'https://cdn.getgist.com/a.png',
                    'content_type' => 'image/png',
                    'size' => 3,
                ],
                'extra' => 'ignored',
            ]);

            $result = $client->assets->upload($stream);

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => 3],
                $result,
            );
            self::assertSame(1, $client->http->requestCount());
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @return array{0: HttpRequest, 1: string, 2: string}
     */
    private function assertUploadRequest(TestClient $client): array
    {
        self::assertSame(1, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/assets', $request->url);
        $body = $request->body;
        self::assertIsString($body);
        $contentType = $request->headers['Content-Type'] ?? null;
        self::assertIsString($contentType);
        self::assertMatchesRegularExpression(
            '/^multipart\/form-data; boundary=(GistAPI-[0-9a-f]{32})$/',
            $contentType,
        );
        self::assertSame(1, preg_match('/boundary=(GistAPI-[0-9a-f]{32})$/', $contentType, $matches));
        $boundary = $matches[1];
        self::assertSame((string) strlen($body), $request->headers['Content-Length'] ?? null);
        self::assertStringStartsWith("--{$boundary}\r\n", $body);
        self::assertStringEndsWith("--{$boundary}--\r\n", $body);

        return [$request, $boundary, $body];
    }
}
