<?php

declare(strict_types=1);

namespace Gist\Api;

use Gist\Api\Internal\Response;
use Gist\Api\Internal\Transport;
use Gist\Api\Internal\Validation;
use LogicException;
use ReflectionClass;

class Client
{
    public const DEFAULT_BASE_URL = 'https://api.getgist.com';

    /**
     * Resource keys are lazily resolved to these classes; resource classes
     * are supplied by the resource implementation pass.
     *
     * @var array<string, string>
     */
    private const RESOURCE_CLASSES = [
        'contacts' => 'Gist\\Api\\Resources\\Contacts',
        'conversations' => 'Gist\\Api\\Resources\\Conversations',
        'events' => 'Gist\\Api\\Resources\\Events',
        'tags' => 'Gist\\Api\\Resources\\Tags',
        'subscriptionTypes' => 'Gist\\Api\\Resources\\SubscriptionTypes',
        'segments' => 'Gist\\Api\\Resources\\Segments',
        'forms' => 'Gist\\Api\\Resources\\Forms',
        'campaigns' => 'Gist\\Api\\Resources\\Campaigns',
        'teams' => 'Gist\\Api\\Resources\\Teams',
        'teammates' => 'Gist\\Api\\Resources\\Teammates',
        'companies' => 'Gist\\Api\\Resources\\Companies',
        'companyProperties' => 'Gist\\Api\\Resources\\CompanyProperties',
        'contactNotes' => 'Gist\\Api\\Resources\\Notes',
        'companyNotes' => 'Gist\\Api\\Resources\\Notes',
        'pipelines' => 'Gist\\Api\\Resources\\Pipelines',
        'stages' => 'Gist\\Api\\Resources\\Stages',
        'deals' => 'Gist\\Api\\Resources\\Deals',
        'articles' => 'Gist\\Api\\Resources\\Articles',
        'collections' => 'Gist\\Api\\Resources\\Collections',
        'helpCenter' => 'Gist\\Api\\Resources\\HelpCenter',
        'articleRedirects' => 'Gist\\Api\\Resources\\ArticleRedirects',
        'ticketTypes' => 'Gist\\Api\\Resources\\TicketTypes',
        'ticketStates' => 'Gist\\Api\\Resources\\TicketStates',
        'tickets' => 'Gist\\Api\\Resources\\Tickets',
        'ideas' => 'Gist\\Api\\Resources\\Ideas',
        'ideaIssues' => 'Gist\\Api\\Resources\\IdeaIssues',
        'insights' => 'Gist\\Api\\Resources\\Insights',
        'boards' => 'Gist\\Api\\Resources\\Boards',
        'roadmap' => 'Gist\\Api\\Resources\\Roadmap',
        'posts' => 'Gist\\Api\\Resources\\Posts',
        'assets' => 'Gist\\Api\\Resources\\Assets',
        'newsCenters' => 'Gist\\Api\\Resources\\NewsCenters',
        'newsItems' => 'Gist\\Api\\Resources\\NewsItems',
        'ecommerce' => 'Gist\\Api\\Resources\\Ecommerce',
    ];

    public readonly string $baseUrl;

    private readonly Transport $transport;

    /** @var array<string, object> */
    private array $resources = [];

    public function __construct(
        #[\SensitiveParameter] mixed $accessToken,
        mixed $baseUrl = self::DEFAULT_BASE_URL,
        mixed $openTimeout = 5,
        mixed $readTimeout = 30,
        mixed $maxRetries = 2,
    ) {
        $token = Validation::normalizeToken($accessToken);
        $normalizedBaseUrl = Validation::normalizeBaseUrl($baseUrl);
        $normalizedOpenTimeout = Validation::validateTimeout('open_timeout', $openTimeout);
        $normalizedReadTimeout = Validation::validateTimeout('read_timeout', $readTimeout);
        $normalizedMaxRetries = Validation::validateMaxRetries($maxRetries);
        $this->baseUrl = $normalizedBaseUrl;
        $this->transport = $this->createTransport(
            $token,
            $normalizedBaseUrl,
            $normalizedOpenTimeout,
            $normalizedReadTimeout,
            $normalizedMaxRetries,
        );
    }

    public function tokenInfo(): mixed
    {
        return Response::plain($this->transport->requestRaw('GET', '/token/info', expect: 'workspace_id'));
    }

    public function __get(string $name): mixed
    {
        if (!array_key_exists($name, self::RESOURCE_CLASSES)) {
            throw new \Error('Undefined property: ' . self::class . '::$' . $name);
        }
        if (array_key_exists($name, $this->resources)) {
            return $this->resources[$name];
        }

        $class = self::RESOURCE_CLASSES[$name];
        $arguments = [$this->transport];
        if ($name === 'contactNotes') {
            $arguments[] = 'contacts';
        } elseif ($name === 'companyNotes') {
            $arguments[] = 'companies';
        }
        $this->resources[$name] = self::instantiate($class, $arguments);

        return $this->resources[$name];
    }

    public function __set(string $name, mixed $value): void
    {
        throw new \Error('Cannot write property ' . self::class . '::$' . $name);
    }

    public function __isset(string $name): bool
    {
        return array_key_exists($name, self::RESOURCE_CLASSES);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['base_url' => $this->baseUrl];
    }

    public function __toString(): string
    {
        return sprintf('#<%s base_url="%s">', self::class, $this->baseUrl);
    }

    protected function createTransport(
        #[\SensitiveParameter] string $accessToken,
        string $baseUrl,
        float $openTimeout,
        float $readTimeout,
        int $maxRetries,
    ): Transport {
        return new Transport($accessToken, $baseUrl, $openTimeout, $readTimeout, $maxRetries);
    }

    /**
     * @param list<mixed> $arguments
     */
    private static function instantiate(string $class, array $arguments): object
    {
        if (!class_exists($class)) {
            throw new LogicException('Resource class ' . $class . ' is not available');
        }
        $reflection = new ReflectionClass($class);

        return $reflection->newInstanceArgs($arguments);
    }
}
