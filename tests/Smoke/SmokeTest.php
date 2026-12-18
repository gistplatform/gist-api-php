<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Smoke;

use Gist\Api\Client;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\Smoke\Runner;
use Gist\Api\Smoke\Smoke;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/scripts/smoke/Guard.php';
require_once dirname(__DIR__, 2) . '/scripts/smoke/Smoke.php';
require_once dirname(__DIR__, 2) . '/scripts/smoke/Runner.php';

final class SmokeTest extends TestCase
{
    public function testMissingOrBlankApiKeyExitsNonzeroWithoutCreatingClientOrRequest(): void
    {
        foreach ([[], ['GIST_API_KEY' => ''], ['GIST_API_KEY' => " \t\n"], ['GIST_API_KEY' => 123]] as $env) {
            $calls = 0;
            $stdout = fopen('php://memory', 'w+');
            $stderr = fopen('php://memory', 'w+');
            self::assertIsResource($stdout);
            self::assertIsResource($stderr);

            $code = Runner::main($env, [
                'clientFactory' => function (string $key) use (&$calls): Client {
                    $calls++;
                    return new TestClient($key);
                },
                'stdout' => $stdout,
                'stderr' => $stderr,
                'runId' => 'run42',
                'sleep' => static function (): void {
                },
                'badClientFactory' => $this->badTokenClient(...),
                'unreachableClientFactory' => $this->unreachableClient(...),
            ]);

            self::assertSame(2, $code);
            self::assertSame(0, $calls);
            self::assertSame('', $this->streamText($stdout));
            self::assertStringContainsString('GIST_API_KEY', $this->streamText($stderr));
        }
    }

    public function testInvalidCredentialAbortsBeforeAnyRequestAndRedactsCredential(): void
    {
        $key = "secret-key-123\r\nX-Injected: marker";
        $http = new ScriptedHttpClient();
        $calls = 0;
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $code = Runner::main(['GIST_API_KEY' => $key], [
            'clientFactory' => function (string $receivedKey) use ($http, &$calls): Client {
                $calls++;
                return new TestClient($receivedKey, http: $http);
            },
            'stdout' => $stdout,
            'stderr' => $stderr,
            'runId' => 'run42',
            'sleep' => static function (): void {
            },
            'badClientFactory' => $this->badTokenClient(...),
            'unreachableClientFactory' => $this->unreachableClient(...),
        ]);

        self::assertSame(1, $code);
        self::assertSame(1, $calls);
        self::assertSame(0, $http->requestCount());
        $output = $this->streamText($stdout) . $this->streamText($stderr);
        self::assertStringNotContainsString('secret-key-123', $output);
        self::assertStringNotContainsString('X-Injected', $output);
    }

    public function testMismatchedWorkspaceAbortsAfterTokenInfoReadWithZeroWrites(): void
    {
        $key = 'credential-secret-mismatch';
        $http = new ScriptedHttpClient();
        $http->json(200, ['workspace_id' => 'other-workspace']);
        $client = new TestClient($key, http: $http);

        [$code, $output, $stdout, $stderr] = $this->runMain($client, $key);

        self::assertSame(1, $code);
        self::assertStringContainsString('workspace identity mismatch', $this->streamText($stderr));
        self::assertStringNotContainsString($key, $output);
        self::assertStringNotContainsString('other-workspace', $output);
        self::assertSame(1, $http->requestCount());
        $first = $http->requests()[0];
        self::assertSame('GET', $first->method);
        self::assertSame('https://api.getgist.com/token/info', $first->url);
        self::assertSame(0, $this->writeCount($http));
    }

    public function testMalformedWorkspaceIdentityAbortsWithZeroWrites(): void
    {
        $cases = [
            'missing' => static fn (ScriptedHttpClient $http) => $http->json(200, []),
            'null' => static fn (ScriptedHttpClient $http) => $http->json(200, ['workspace_id' => null]),
            'integer' => static fn (ScriptedHttpClient $http) => $http->json(200, ['workspace_id' => 123]),
            'trailing-space' => static fn (ScriptedHttpClient $http) => $http->json(200, ['workspace_id' => '4uowcpnl ']),
            'uppercase' => static fn (ScriptedHttpClient $http) => $http->json(200, ['workspace_id' => '4UOWCPNL']),
            'array' => static fn (ScriptedHttpClient $http) => $http->json(200, ['workspace_id' => ['4uowcpnl']]),
            'scalar-body' => static fn (ScriptedHttpClient $http) => $http->raw(200, '"4uowcpnl"'),
            'list-body' => static fn (ScriptedHttpClient $http) => $http->raw(200, '["4uowcpnl"]'),
        ];

        foreach ($cases as $label => $script) {
            $key = 'credential-secret-' . $label;
            $http = new ScriptedHttpClient();
            $script($http);
            $client = new TestClient($key, http: $http);

            [$code, $output, , $stderr] = $this->runMain($client, $key);

            self::assertSame(1, $code, $label);
            self::assertStringContainsString('workspace identity mismatch', $this->streamText($stderr), $label);
            self::assertStringNotContainsString($key, $output, $label);
            self::assertSame(1, $http->requestCount(), $label);
            self::assertSame('GET', $http->requests()[0]->method, $label);
            self::assertSame('https://api.getgist.com/token/info', $http->requests()[0]->url, $label);
            self::assertSame(0, $this->writeCount($http), $label);
        }
    }

    public function testTokenInfoFailureAbortsWithZeroWritesAndRedactsCredentialAndRawResponse(): void
    {
        $key = 'credential-secret-token-info';
        $marker = 'RAW-SECRET-RESPONSE-MARKER';
        $cases = [
            'http-401' => static function (ScriptedHttpClient $http) use ($key, $marker): void {
                $http->raw(401, '{"message":"' . $key . ' ' . $marker . '","errors":[{"message":"' . $marker . '"}]}');
            },
            'invalid-json' => static function (ScriptedHttpClient $http) use ($key, $marker): void {
                $http->raw(200, $key . ' ' . $marker);
            },
            'connection-failure' => static function (ScriptedHttpClient $http) use ($key, $marker): void {
                $http->fail(TransportFailure::connect(new RuntimeException($key . ' ' . $marker)));
            },
        ];

        foreach ($cases as $label => $script) {
            $http = new ScriptedHttpClient();
            $script($http);
            $client = new TestClient($key, maxRetries: 0, http: $http);

            [$code, $output, , $stderr] = $this->runMain($client, $key);

            self::assertSame(1, $code, $label);
            self::assertStringContainsString('token_info failed', $this->streamText($stderr), $label);
            self::assertStringNotContainsString($key, $output, $label);
            self::assertStringNotContainsString($marker, $output, $label);
            self::assertSame(1, $http->requestCount(), $label);
            self::assertSame('GET', $http->requests()[0]->method, $label);
            self::assertSame('https://api.getgist.com/token/info', $http->requests()[0]->url, $label);
            self::assertSame(0, $this->writeCount($http), $label);
        }
    }

    public function testMatchingWorkspacePassesGuardBeforeSmokeStarts(): void
    {
        $key = 'credential-secret-valid';
        $http = new ScriptedHttpClient();
        $http->json(200, ['workspace_id' => '4uowcpnl']);
        $client = new TestClient($key, http: $http);

        [$code, $output] = $this->runMain($client, $key);

        self::assertSame(1, $code);
        self::assertGreaterThanOrEqual(2, $http->requestCount());
        $requests = $http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/token/info', $requests[0]->url);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/teammates', $requests[1]->url);
        self::assertStringNotContainsString($key, $output);
        self::assertStringContainsString('FAIL teammates.list', $output);
        self::assertStringContainsString(
            'SKIP collections.update: the API returns 500 until convertfox-external-api#97 is fixed',
            $output
        );
        self::assertStringContainsString('counts: passed=', $output);
        self::assertStringContainsString('failed=', $output);
    }

    public function testClientFactoryFailureRedactsExceptionDetails(): void
    {
        $key = 'credential-secret-factory';
        $marker = 'RAW-FACTORY-MARKER';
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $code = Runner::main(['GIST_API_KEY' => $key], [
            'clientFactory' => static function (string $receivedKey) use ($marker): Client {
                throw new RuntimeException($receivedKey . ' ' . $marker);
            },
            'stdout' => $stdout,
            'stderr' => $stderr,
            'runId' => 'run42',
            'sleep' => static function (): void {
            },
            'badClientFactory' => $this->badTokenClient(...),
            'unreachableClientFactory' => $this->unreachableClient(...),
        ]);

        $output = $this->streamText($stdout) . $this->streamText($stderr);
        self::assertSame(1, $code);
        self::assertStringContainsString('client initialization failed', $output);
        self::assertStringNotContainsString($key, $output);
        self::assertStringNotContainsString($marker, $output);
    }

    public function testSmokeStepFailureNeverOutputsCredentialOrRawResponse(): void
    {
        $key = 'credential-secret-redaction';
        $marker = 'RAW-SECRET-STEP-RESPONSE';
        $http = new ScriptedHttpClient();
        $http->json(200, ['workspace_id' => '4uowcpnl']);
        $http->raw(
            500,
            '{"message":"' . $key . ' ' . $marker . '","errors":[{"message":"' . $key . ' ' . $marker . '"}]}'
        );
        $client = new TestClient($key, http: $http);

        [$code, $output] = $this->runMain($client, $key);

        self::assertSame(1, $code);
        self::assertStringContainsString('FAIL teammates.list (HTTP 500)', $output);
        self::assertStringNotContainsString($key, $output);
        self::assertStringNotContainsString($marker, $output);
        self::assertStringContainsString('counts: passed=', $output);
    }

    public function testContactLifecycleUpsertsSameIdAndUsesUniqueT3TestLabels(): void
    {
        $runId = 'run42';
        $email = 't3test-php-run42-contact@example.com';
        $updatedName = 't3test-php-run42-contact-updated';
        $http = new ScriptedHttpClient();
        $http->json(200, ['contact' => ['id' => 'c-1', 'name' => 't3test-php-run42-contact']]);
        $http->json(200, ['contact' => ['id' => 'c-1']]);
        $http->json(200, ['contact' => ['id' => 'c-1', 'email' => $email]]);
        $http->json(200, ['contact' => ['id' => 'c-1', 'name' => $updatedName]]);
        $http->json(200, ['contact' => ['id' => 'c-1', 'email' => $email, 'name' => $updatedName]]);
        $client = new TestClient('tok', http: $http);

        $smoke = new Smoke(
            $client,
            runId: $runId,
            sleep: static function (): void {
            },
            badClientFactory: $this->badTokenClient(...),
            unreachableClientFactory: $this->unreachableClient(...),
        );
        $smoke->checkContacts();

        self::assertSame(4, $smoke->passedCount());
        self::assertSame(0, $smoke->failureCount());
        self::assertSame([], $smoke->skips());
        self::assertSame(5, $http->requestCount());
        $requests = $http->requests();

        self::assertSame('POST', $requests[0]->method);
        self::assertSame('https://api.getgist.com/contacts', $requests[0]->url);
        $createBody = json_decode((string) $requests[0]->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($email, $createBody['email']);
        self::assertSame('t3test-php-run42-contact', $createBody['name']);

        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/contacts/c-1', $requests[1]->url);

        self::assertSame('GET', $requests[2]->method);
        self::assertStringStartsWith('https://api.getgist.com/contacts?email=', $requests[2]->url);
        parse_str((string) parse_url($requests[2]->url, PHP_URL_QUERY), $query);
        self::assertSame($email, $query['email'] ?? null);

        self::assertSame('POST', $requests[3]->method);
        self::assertSame('https://api.getgist.com/contacts', $requests[3]->url);
        $upsertBody = json_decode((string) $requests[3]->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('c-1', $upsertBody['id']);
        self::assertSame('GET', $requests[4]->method);
        self::assertSame($requests[2]->url, $requests[4]->url);
        self::assertSame($updatedName, $upsertBody['name']);

        $report = $smoke->report();
        self::assertStringContainsString('counts: passed=4 failed=0 skipped=0', $report);
        self::assertStringNotContainsString('FAIL', $report);
    }

    /**
     * @return array{0: int, 1: string, 2: resource, 3: resource}
     */
    private function runMain(Client $client, string $key): array
    {
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);
        $code = Runner::main(['GIST_API_KEY' => $key], [
            'clientFactory' => static fn (string $receivedKey): Client => $client,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'runId' => 'run42',
            'sleep' => static function (): void {
            },
            'badClientFactory' => $this->badTokenClient(...),
            'unreachableClientFactory' => $this->unreachableClient(...),
        ]);
        $output = $this->streamText($stdout) . $this->streamText($stderr);

        return [$code, $output, $stdout, $stderr];
    }

    private function badTokenClient(): Client
    {
        $http = new ScriptedHttpClient();
        $http->raw(401, '{"errors":[{"message":"Unauthorized"}]}');
        return new TestClient('bad', http: $http);
    }

    private function unreachableClient(): Client
    {
        $http = new ScriptedHttpClient();
        $http->fail(TransportFailure::connect(new RuntimeException('refused')));
        return new TestClient('x', maxRetries: 0, http: $http);
    }

    private function writeCount(ScriptedHttpClient $http): int
    {
        $writes = 0;
        foreach ($http->requests() as $request) {
            if (!in_array($request->method, ['GET', 'HEAD'], true)) {
                $writes++;
            }
        }
        return $writes;
    }

    /**
     * @param resource $stream
     */
    private function streamText($stream): string
    {
        rewind($stream);
        $text = stream_get_contents($stream);
        return $text === false ? '' : $text;
    }
}
