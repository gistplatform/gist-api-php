<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\Client;
use Gist\Api\Resources;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class ClientTest extends TestCase
{
    public function testCORE_001_client_defaults_to_public_api_base_url(): void
    {
        $client = new Client('tok');

        self::assertSame('https://api.getgist.com', Client::DEFAULT_BASE_URL);
        self::assertSame(Client::DEFAULT_BASE_URL, $client->baseUrl);
    }

    public function testCORE_002_client_rejects_null_token(): void
    {
        try {
            new Client(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('access_token is required', $exception->getMessage());
        }
    }

    public function testCORE_003_client_rejects_blank_token(): void
    {
        foreach (['', '   '] as $token) {
            try {
                new Client($token);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('access_token is required', $exception->getMessage());
            }
        }
    }

    public function testCORE_004_client_normalizes_tokens_with_or_without_bearer_prefix(): void
    {
        foreach (['tok', 'Bearer tok', 'bearer  tok'] as $token) {
            $http = new ScriptedHttpClient();
            $http->json(200, ['workspace_id' => 'abc', 'token_type' => 'api_key', 'expires_in' => 0]);
            $client = new TestClient($token, http: $http);

            self::assertSame(['workspace_id' => 'abc', 'token_type' => 'api_key', 'expires_in' => 0], $client->tokenInfo());
            self::assertSame(1, $http->requestCount());
            $request = $http->lastRequest();
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertSame('https://api.getgist.com/token/info', $request->url);
        }
    }

    public function testCORE_005_client_rejects_control_characters_in_token_without_echoing_it(): void
    {
        $token = "secret-value\r\nX-Injected: evil";
        try {
            new Client($token);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('access_token contains invalid characters', $exception->getMessage());
            self::assertStringNotContainsString('secret-value', $exception->getMessage());
            self::assertStringNotContainsString('Injected', $exception->getMessage());
        }
    }

    public function testCORE_006_client_strips_trailing_slash_from_base_url(): void
    {
        $client = new Client('tok', 'https://example.test/');

        self::assertSame('https://example.test', $client->baseUrl);
    }

    public function testCORE_007_client_requests_use_base_url_with_or_without_trailing_slash(): void
    {
        foreach (['https://example.test/', 'https://example.test'] as $baseUrl) {
            $http = new ScriptedHttpClient();
            $http->json(200, ['workspace_id' => 'abc']);
            $client = new TestClient('tok', $baseUrl, http: $http);

            $client->tokenInfo();

            self::assertSame(1, $http->requestCount());
            self::assertSame('https://example.test/token/info', $http->lastRequest()->url);
        }
    }

    public function testCORE_008_client_rejects_invalid_base_url(): void
    {
        foreach (['ftp://x', 'nope'] as $baseUrl) {
            try {
                new Client('tok', $baseUrl);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('base_url must be an http(s) URL', $exception->getMessage());
            }
        }
    }

    public function testCORE_009_client_rejects_base_url_with_credentials_query_or_fragment(): void
    {
        $message = 'base_url must be an http(s) URL without credentials, query or fragment';
        foreach (['https://u:p@x.test', 'https://x.test?a=1', 'https://x.test#f'] as $baseUrl) {
            try {
                new Client('tok', $baseUrl);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testCORE_010_client_rejects_negative_max_retries(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Client('tok', maxRetries: -1);
    }

    public function testCORE_011_client_rejects_non_integer_max_retries(): void
    {
        foreach (['2', 1.5, true] as $value) {
            try {
                new Client('tok', maxRetries: $value);
                self::fail('Expected TypeError');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testCORE_012_client_accepts_zero_max_retries(): void
    {
        $client = new Client('tok', maxRetries: 0);

        self::assertSame('https://api.getgist.com', $client->baseUrl);
    }

    public function testCORE_013_client_rejects_non_positive_or_non_numeric_timeouts(): void
    {
        foreach ([0, -1] as $value) {
            try {
                new Client('tok', openTimeout: $value);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
            try {
                new Client('tok', readTimeout: $value);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        foreach (['5'] as $value) {
            try {
                new Client('tok', openTimeout: $value);
                self::fail('Expected TypeError');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
            try {
                new Client('tok', readTimeout: $value);
                self::fail('Expected TypeError');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testCORE_014_client_representation_hides_the_access_token(): void
    {
        $client = new Client('tok');
        $string = (string) $client;
        $dump = print_r($client, true);

        self::assertStringContainsString('https://api.getgist.com', $string);
        self::assertStringNotContainsString('tok', $string);
        self::assertStringContainsString('https://api.getgist.com', $dump);
        self::assertStringNotContainsString('tok', $dump);
    }

    public function testCORE_015_client_representation_shows_custom_base_url(): void
    {
        $client = new Client('tok', 'https://example.test');
        $string = (string) $client;

        self::assertStringContainsString('https://example.test', $string);
        self::assertStringNotContainsString('tok', $string);
    }

    public function testCORE_016_client_exposes_no_token_reader(): void
    {
        $client = new Client('tok');

        self::assertFalse(method_exists($client, 'accessToken'));
        self::assertFalse(method_exists($client, 'token'));
        self::assertFalse(property_exists($client, 'accessToken'));
        self::assertFalse(property_exists($client, 'token'));
        self::assertFalse(isset($client->accessToken));
        self::assertFalse(isset($client->token));
    }

    public function testCORE_017_token_info_gets_token_info_and_returns_whole_body(): void
    {
        $http = new ScriptedHttpClient();
        $expected = ['workspace_id' => 'abc', 'token_type' => 'api_key', 'expires_in' => 0];
        $http->json(200, $expected);
        $client = new TestClient('tok', http: $http);

        self::assertSame($expected, $client->tokenInfo());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/token/info', $request->url);
        self::assertNull($request->body);
    }

    public function testCORE_018_token_info_raises_unprocessable_entity_for_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->tokenInfo();
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError) {
            self::assertSame(1, $http->requestCount());
        }
    }

    public function testCORE_019_requests_send_accept_and_user_agent_headers_with_no_content_type_on_get(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['workspace_id' => 'abc']);
        $client = new TestClient('tok', http: $http);

        $client->tokenInfo();

        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertSame('gist-api-php/1.0.0 php/' . PHP_VERSION, $request->headers['User-Agent'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testCORE_020_client_builds_each_resource_once_per_client(): void
    {
        $client = new TestClient();
        $other = new TestClient();
        foreach ([
            'contacts', 'conversations', 'events', 'tags', 'subscriptionTypes',
            'segments', 'forms', 'campaigns', 'teams', 'teammates',
        ] as $name) {
            self::assertIsObject($client->{$name});
            self::assertSame($client->{$name}, $client->{$name});
            self::assertNotSame($client->{$name}, $other->{$name});
        }
        self::assertSame(0, $client->http->requestCount());
        self::assertSame(0, $other->http->requestCount());
    }

    public function testCORE_021_client_exposes_remaining_resource_readers(): void
    {
        $client = new TestClient();
        $readers = [
            'companies' => Resources\Companies::class,
            'companyProperties' => Resources\CompanyProperties::class,
            'contactNotes' => Resources\Notes::class,
            'companyNotes' => Resources\Notes::class,
            'pipelines' => Resources\Pipelines::class,
            'stages' => Resources\Stages::class,
            'deals' => Resources\Deals::class,
            'articles' => Resources\Articles::class,
            'collections' => Resources\Collections::class,
            'helpCenter' => Resources\HelpCenter::class,
            'articleRedirects' => Resources\ArticleRedirects::class,
            'ticketTypes' => Resources\TicketTypes::class,
            'ticketStates' => Resources\TicketStates::class,
            'tickets' => Resources\Tickets::class,
            'ideas' => Resources\Ideas::class,
            'ideaIssues' => Resources\IdeaIssues::class,
            'insights' => Resources\Insights::class,
            'boards' => Resources\Boards::class,
            'roadmap' => Resources\Roadmap::class,
            'posts' => Resources\Posts::class,
            'assets' => Resources\Assets::class,
            'newsCenters' => Resources\NewsCenters::class,
            'newsItems' => Resources\NewsItems::class,
            'ecommerce' => Resources\Ecommerce::class,
        ];

        foreach ($readers as $name => $class) {
            self::assertInstanceOf($class, $client->{$name});
            self::assertSame($client->{$name}, $client->{$name});
        }
        self::assertNotSame($client->contactNotes, $client->companyNotes);
        self::assertSame(0, $client->http->requestCount());
    }

    public function testExportHidesCredentialsIncludingNestedResources(): void
    {
        $client = new Client('example-private-token');
        foreach ([
            $client->companies,
            $client->ideas,
            $client->ideaIssues,
            $client->insights,
            $client->boards,
            $client->roadmap,
            $client->posts,
            $client->ecommerce->stores,
            $client,
        ] as $object) {
            self::assertStringNotContainsString('example-private-token', var_export($object, true));
        }
    }

    public function testResourceReadersCannotBeOverwritten(): void
    {
        $client = new Client('tok');
        foreach ([[$client, 'contacts'], [$client->ecommerce, 'stores']] as [$owner, $name]) {
            $original = $owner->{$name};
            try {
                $owner->{$name} = new \stdClass();
                self::fail('Resource assignment succeeded');
            } catch (\Error) {
                self::assertSame($original, $owner->{$name});
            }
        }
    }

    public function testCredentialTraceProtection(): void
    {
        $previous = ini_set('zend.exception_ignore_args', PHP_VERSION_ID >= 80200 ? '0' : '1');
        try {
            foreach (['trace-dummy-secret', 'trace-dummy-secret invalid'] as $token) {
                try {
                    new Client($token, 'bad-url');
                    self::fail('Expected validation failure');
                } catch (InvalidArgumentException $error) {
                    self::assertStringNotContainsString('trace-dummy', $error->getTraceAsString());
                    foreach ($error->getTrace() as $frame) {
                        self::assertFalse(in_array($token, $frame['args'] ?? [], true));
                    }
                }
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    public function testListCannotBeUsedAsAttributes(): void
    {
        $client = new TestClient();
        $this->expectException(InvalidArgumentException::class);
        try {
            $client->contacts->create(['ada@example.com']);
        } finally {
            self::assertSame(0, $client->http->requestCount());
        }
    }
}
