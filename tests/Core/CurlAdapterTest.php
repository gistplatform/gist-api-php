<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\Transport;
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
