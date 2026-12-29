<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\CurlHttpClient;
use Gist\Api\Internal\HttpClient;
use Gist\Api\Internal\Transport;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\Tests\Support\LoopbackServer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CurlAdapterTest extends TestCase
{
    public function testCORE_124_failure_closing_connection_does_not_discard_response(): void
    {
        $server = LoopbackServer::startOk();
        try {
            $transport = new Transport('tok', $server->url(), 2.0, 2.0, 0);

            $result = $transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);

            self::assertIsArray($result);
            self::assertSame('abc', $result['workspace_id'] ?? null);
            $server->waitFor(static fn (array $state): bool => count($state['requests']) >= 1);
            $state = $server->state();
            self::assertCount(1, $state['requests']);
            self::assertSame(['/contacts'], $state['paths']);
            self::assertStringContainsString("POST /contacts HTTP/", $state['requests'][0]);
            self::assertStringContainsString('Authorization: Bearer tok', $state['requests'][0]);
            self::assertStringContainsString('{"email":"a@example.com"}', $state['requests'][0]);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackBodylessPostOmitsFormContentTypeAndChunkedEncoding(): void
    {
        $server = LoopbackServer::startOk();
        try {
            $transport = new Transport('tok', $server->url(), 2.0, 2.0, 0);

            $refresh = $transport->request('POST', '/ideas/42/issues/7/refresh');
            $created = $transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);
            $boundary = '----gist-test-boundary';
            $multipart = "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"note.txt\"\r\n"
                . "Content-Type: text/plain\r\n\r\n"
                . "hello\r\n"
                . "--{$boundary}--\r\n";
            $uploaded = $transport->requestRaw(
                'POST',
                '/upload',
                rawBody: $multipart,
                contentType: 'multipart/form-data; boundary=' . $boundary,
            );

            self::assertIsArray($refresh);
            self::assertIsArray($created);
            self::assertInstanceOf(\stdClass::class, $uploaded);
            $server->waitFor(static fn (array $state): bool => count($state['requests']) >= 3);
            $state = $server->state();
            self::assertSame(
                ['/ideas/42/issues/7/refresh', '/contacts', '/upload'],
                $state['paths']
            );
            self::assertCount(3, $state['requests']);

            $bodyless = $state['requests'][0];
            self::assertStringStartsWith('POST /ideas/42/issues/7/refresh HTTP/', $bodyless);
            self::assertStringContainsString("Authorization: Bearer tok\r\n", $bodyless);
            self::assertStringNotContainsStringIgnoringCase('content-type:', $bodyless);
            self::assertStringNotContainsStringIgnoringCase('transfer-encoding:', $bodyless);
            self::assertStringNotContainsStringIgnoringCase('chunked', $bodyless);
            self::assertStringEndsWith("\r\n\r\n", $bodyless);

            $json = $state['requests'][1];
            self::assertStringStartsWith('POST /contacts HTTP/', $json);
            self::assertStringContainsString("Content-Type: application/json\r\n", $json);
            self::assertStringEndsWith('{"email":"a@example.com"}', $json);

            $multipartRequest = $state['requests'][2];
            self::assertStringStartsWith('POST /upload HTTP/', $multipartRequest);
            self::assertStringContainsString(
                "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
                $multipartRequest,
            );
            self::assertStringEndsWith($multipart, $multipartRequest);
        } finally {
            $server->stop();
        }
    }

    public function testCORE_131_delete_is_not_resent_when_connection_closes_without_response(): void
    {
        $server = LoopbackServer::startClose();
        try {
            $transport = new Transport('t', $server->url(), 2.0, 2.0, 0);

            try {
                $transport->request('DELETE', '/contacts/1');
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                self::assertNotNull($error->getPrevious());
                self::assertNotNull($error->cause);
            }

            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 1);
            usleep(50_000);
            self::assertSame(1, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testCORE_132_get_retries_closed_connection_exactly_max_retries_times(): void
    {
        $server = LoopbackServer::startClose();
        try {
            $pauses = [];
            $transport = new Transport(
                't',
                $server->url(),
                2.0,
                2.0,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );

            try {
                $transport->request('GET', '/teams');
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                self::assertNotNull($error->getPrevious());
            }

            self::assertCount(2, $pauses);
            self::assertSame([0.5, 1.0], $pauses);
            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 3);
            usleep(50_000);
            self::assertSame(3, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackStalledReadTimesOutAsReadTimeoutIndependentOfOpenTimeout(): void
    {
        $server = LoopbackServer::startStall();
        try {
            $transport = new Transport('tok', $server->url(), 2.0, 0.2, 0);
            $started = microtime(true);

            try {
                $transport->request('GET', '/stall');
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                $elapsed = microtime(true) - $started;
                self::assertStringStartsWith('read timeout:', $error->getMessage());
                self::assertNotNull($error->getPrevious());
                self::assertGreaterThanOrEqual(0.1, $elapsed);
                self::assertLessThan(1.5, $elapsed);
            }
            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 1);
            self::assertSame(1, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackStalledReadDoesNotRetryPostEvenWithRetriesAllowed(): void
    {
        $server = LoopbackServer::startStall();
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                $server->url(),
                2.0,
                0.2,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );
            $started = microtime(true);

            try {
                $transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                $elapsed = microtime(true) - $started;
                self::assertStringStartsWith('read timeout:', $error->getMessage());
                self::assertLessThan(1.0, $elapsed);
            }

            self::assertSame([], $pauses);
            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 1);
            usleep(50_000);
            self::assertSame(1, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackRejectedCertificateIsTlsConnectionErrorAndNotRetried(): void
    {
        if (!function_exists('openssl_pkey_new')) {
            self::markTestSkipped('OpenSSL extension is required to generate a fixture certificate');
        }
        [$certificate, $privateKey, $directory] = $this->selfSignedCertificate();
        $server = LoopbackServer::startTls($certificate, $privateKey);
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                'https://127.0.0.1:' . $server->port,
                2.0,
                2.0,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );

            try {
                $transport->request('GET', '/teams');
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                self::assertStringStartsWith('TLS error:', $error->getMessage());
                self::assertNotNull($error->getPrevious());
                self::assertNotNull($error->cause);
            }
            self::assertSame([], $pauses);
        } finally {
            $server->stop();
            @unlink($certificate);
            @unlink($privateKey);
            @rmdir($directory);
        }
    }

    public function testLoopbackRedirectsAreNotFollowed(): void
    {
        $server = LoopbackServer::startRedirect();
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                $server->url(),
                2.0,
                2.0,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );

            try {
                $transport->request('GET', '/original');
                self::fail('Expected ApiError');
            } catch (ApiError $error) {
                self::assertSame(ApiError::class, $error::class);
                self::assertSame(302, $error->status);
                self::assertSame('', $error->body);
                self::assertSame([], $pauses);
            }
            $server->waitFor(static fn (array $state): bool => count($state['requests']) >= 1);
            usleep(50_000);
            $state = $server->state();
            self::assertSame(['/original'], $state['paths']);
            self::assertCount(1, $state['requests']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackLostPostResponseIsSentOnceEvenWithRetriesAllowed(): void
    {
        $server = LoopbackServer::startClose();
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                $server->url(),
                2.0,
                2.0,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );

            try {
                $transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                self::assertNotNull($error->getPrevious());
            }
            self::assertSame([], $pauses);
            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 1);
            usleep(50_000);
            self::assertSame(1, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackConnectionRefusedIsConnectPhaseAndRetryableForPost(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($probe === false) {
            self::markTestSkipped('Unable to allocate loopback port: ' . $errstr);
        }
        $name = stream_socket_get_name($probe, false);
        fclose($probe);
        self::assertIsString($name);
        $port = (int) substr($name, strrpos($name, ':') + 1);
        $pauses = [];
        $transport = new Transport(
            'tok',
            'http://127.0.0.1:' . $port,
            1.0,
            1.0,
            1,
            null,
            static function (float $seconds) use (&$pauses): void {
                $pauses[] = $seconds;
            },
            static fn (): float => 1_000_000_000.0,
            static fn (float $min, float $max): float => 0.0,
        );

        try {
            $transport->request('POST', '/contacts', body: []);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertNotNull($error->getPrevious());
            self::assertStringNotContainsString('read timeout:', $error->getMessage());
        }
        self::assertCount(1, $pauses);
        self::assertGreaterThanOrEqual(0.5, $pauses[0]);
        self::assertLessThanOrEqual(0.625, $pauses[0]);
    }

    public function testHostnameContainingSslOrTlsIsNotMisclassifiedAsTls(): void
    {
        $classify = new \ReflectionMethod(CurlHttpClient::class, 'classifyCurlError');

        $cases = [
            'dns ssl host' => [
                CURLE_COULDNT_RESOLVE_HOST,
                'Could not resolve host: ssl.example.invalid',
                0.0,
                0.0,
                0,
                'connect',
                'connect',
            ],
            'dns tls host' => [
                CURLE_COULDNT_RESOLVE_HOST,
                'Could not resolve host: tls.example.invalid',
                0.0,
                0.0,
                0,
                'connect',
                'connect',
            ],
            'refused ssl host' => [
                CURLE_COULDNT_CONNECT,
                "Failed to connect to ssl.example.invalid port 443 after 10 ms: Couldn't connect to server",
                0.0,
                0.0,
                0,
                'connect',
                'connect',
            ],
            'unreachable tls host' => [
                CURLE_COULDNT_CONNECT,
                'Failed to connect to tls.example.invalid port 443 after 10 ms: No route to host',
                0.0,
                0.0,
                0,
                'connect',
                'host_unreachable',
            ],
            'connect timeout ssl host' => [
                CURLE_OPERATION_TIMEDOUT,
                'Failed to connect to ssl.example.invalid port 443 after 10 ms: Timeout was reached',
                0.0,
                0.0,
                0,
                'connect',
                'connect_timeout',
            ],
            'tls failure remains tls' => [
                CURLE_SSL_CACERT,
                'SSL certificate problem: self-signed certificate',
                0.01,
                0.01,
                0,
                'connect',
                'tls',
            ],
        ];

        foreach ($cases as $label => [$code, $message, $connectTime, $preTransferTime, $requestSize, $phase, $kind]) {
            $failure = $classify->invoke(null, $code, $message, $connectTime, $preTransferTime, $requestSize);
            self::assertInstanceOf(TransportFailure::class, $failure, $label);
            self::assertSame($phase, $failure->phase, $label);
            self::assertSame($kind, $failure->kind, $label);
        }
    }

    public function testLoopbackHugeFiniteTimeoutsDoNotOverflowMillisecondConversion(): void
    {
        $server = LoopbackServer::startOk();
        try {
            $transport = new Transport('tok', $server->url(), PHP_FLOAT_MAX, PHP_FLOAT_MAX, 0);
            set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
                throw new \ErrorException($message, 0, $severity, $file, $line);
            });
            try {
                $result = $transport->request('GET', '/teams');
            } finally {
                restore_error_handler();
            }
            self::assertIsArray($result);
            self::assertSame('abc', $result['workspace_id'] ?? null);
            self::assertSame(['/teams'], $server->state()['paths']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackSlowProgressingUploadDoesNotTimeOut(): void
    {
        $server = LoopbackServer::startSlowUpload();
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                $server->url(),
                2.0,
                0.25,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );
            $payload = str_repeat('a', 16 * 1024 * 1024);
            $started = microtime(true);
            $result = $transport->requestRaw(
                'POST',
                '/upload',
                rawBody: $payload,
                contentType: 'application/octet-stream',
            );
            $elapsed = microtime(true) - $started;
            self::assertInstanceOf(\stdClass::class, $result);
            self::assertSame('abc', $result->workspace_id ?? null);
            self::assertGreaterThan(0.25, $elapsed);
            self::assertSame([], $pauses);
            $state = $server->state();
            self::assertSame(['/upload'], $state['paths']);
            self::assertCount(1, $state['requests']);
            self::assertStringContainsString('Authorization: Bearer tok', $state['requests'][0]);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackStalledUploadTimesOutAsReadTimeout(): void
    {
        $server = LoopbackServer::startStallUpload();
        try {
            $pauses = [];
            $transport = new Transport(
                'tok',
                $server->url(),
                2.0,
                0.25,
                2,
                null,
                static function (float $seconds) use (&$pauses): void {
                    $pauses[] = $seconds;
                },
                static fn (): float => 1_000_000_000.0,
                static fn (float $min, float $max): float => 0.0,
            );
            $payload = str_repeat('a', 16 * 1024 * 1024);
            $started = microtime(true);
            try {
                $transport->requestRaw(
                    'POST',
                    '/upload',
                    rawBody: $payload,
                    contentType: 'application/octet-stream',
                );
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                $elapsed = microtime(true) - $started;
                self::assertStringStartsWith('read timeout:', $error->getMessage());
                self::assertNotNull($error->getPrevious());
                self::assertGreaterThanOrEqual(0.1, $elapsed);
                self::assertLessThan(1.5, $elapsed);
            }
            self::assertSame([], $pauses);
            $server->waitFor(static fn (array $state): bool => $state['accepts'] >= 1);
            self::assertSame(1, $server->state()['accepts']);
        } finally {
            $server->stop();
        }
    }

    public function testLoopbackExceptionTraceRedactsAuthorizationWithExceptionArgsEnabled(): void
    {
        if (PHP_VERSION_ID < 80200) {
            self::markTestSkipped('SensitiveParameter redaction requires PHP 8.2 or newer');
        }
        foreach ([HttpClient::class, CurlHttpClient::class] as $class) {
            $method = new \ReflectionMethod($class, 'send');
            $parameter = $method->getParameters()[0] ?? null;
            self::assertNotNull($parameter);
            self::assertCount(
                1,
                $parameter->getAttributes(\SensitiveParameter::class),
                $class . '::send must mark its request parameter SensitiveParameter',
            );
        }

        $server = LoopbackServer::startClose();
        try {
            $secret = 'tok-secret-value-123';
            $previousSetting = ini_get('zend.exception_ignore_args');
            ini_set('zend.exception_ignore_args', '0');
            try {
                $transport = new Transport($secret, $server->url(), 2.0, 2.0, 0);
                try {
                    $transport->request('GET', '/teams');
                    self::fail('Expected ConnectionError');
                } catch (ConnectionError $error) {
                    $prior = $error->getPrevious();
                    self::assertNotNull($prior);
                    $trace = $prior->getTrace();
                    $exported = var_export($trace, true);
                    $encoded = json_encode($trace);
                    self::assertIsString($encoded);
                    foreach ([$exported, $encoded, (string) $error] as $rendered) {
                        self::assertStringNotContainsString($secret, $rendered);
                        self::assertStringNotContainsString('Bearer ' . $secret, $rendered);
                    }
                    $sendFrame = null;
                    foreach ($trace as $frame) {
                        if (($frame['function'] ?? null) === 'send' && ($frame['class'] ?? null) === CurlHttpClient::class) {
                            $sendFrame = $frame;
                            break;
                        }
                    }
                    self::assertIsArray($sendFrame);
                    self::assertInstanceOf(\SensitiveParameterValue::class, $sendFrame['args'][0] ?? null);
                }
            } finally {
                if (is_string($previousSetting)) {
                    ini_set('zend.exception_ignore_args', $previousSetting);
                }
            }
        } finally {
            $server->stop();
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function selfSignedCertificate(): array
    {
        $directory = sys_get_temp_dir() . '/gist-api-php-cert-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create certificate directory');
        }
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if ($privateKey === false) {
            throw new RuntimeException('Unable to generate private key');
        }
        $csr = openssl_csr_new(['commonName' => 'localhost'], $privateKey, ['digest_alg' => 'sha256']);
        if ($csr === false) {
            throw new RuntimeException('Unable to generate certificate request');
        }
        $certificate = openssl_csr_sign($csr, null, $privateKey, 1, ['digest_alg' => 'sha256']);
        if ($certificate === false) {
            throw new RuntimeException('Unable to sign certificate');
        }
        $certificatePem = '';
        $privateKeyPem = '';
        if (!openssl_x509_export($certificate, $certificatePem)) {
            throw new RuntimeException('Unable to export certificate');
        }
        if (!openssl_pkey_export($privateKey, $privateKeyPem)) {
            throw new RuntimeException('Unable to export private key');
        }
        $certificatePath = $directory . '/cert.pem';
        $privateKeyPath = $directory . '/key.pem';
        file_put_contents($certificatePath, $certificatePem);
        file_put_contents($privateKeyPath, $privateKeyPem);

        return [$certificatePath, $privateKeyPath, $directory];
    }
}
