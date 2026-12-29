<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Parity;

use Gist\Api\Parity\Contract;
use Gist\Api\Parity\Manifest;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

require_once dirname(__DIR__, 2) . '/scripts/parity/Contract.php';
require_once dirname(__DIR__, 2) . '/scripts/parity/Manifest.php';

final class ParityCheckerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/gist-parity-test-' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testCheckedManifestCoversContractWithinRepository(): void
    {
        $manifest = Manifest::parseFile(dirname(__DIR__, 2) . '/scripts/parity/manifest.json');

        $baseOperations = [
            'client.token_info',
            'contacts.list',
            'contacts.find',
            'contacts.find_by',
            'contacts.create',
            'contacts.delete',
            'contacts.delete_by',
            'contacts.batch_create',
            'contacts.batch_status',
            'contacts.companies',
            'contacts.add_company',
            'contacts.remove_company',
            'conversations.list',
            'conversations.search',
            'conversations.find',
            'conversations.create',
            'conversations.update',
            'conversations.delete',
            'conversations.messages',
            'conversations.reply',
            'conversations.assign',
            'conversations.unassign',
            'conversations.prioritize',
            'conversations.counts',
            'conversations.team_counts',
            'conversations.teammate_counts',
            'conversations.tag',
            'conversations.untag',
            'events.list',
            'events.track',
            'tags.list',
            'tags.create',
            'tags.update',
            'tags.tag_contacts',
            'tags.untag_contacts',
            'tags.delete',
            'subscription_types.list',
            'subscription_types.find',
            'subscription_types.subscribe',
            'subscription_types.unsubscribe',
            'segments.list',
            'segments.find',
            'forms.list',
            'forms.find',
            'forms.submissions',
            'forms.subscribe',
            'campaigns.list',
            'campaigns.find',
            'campaigns.subscribe',
            'campaigns.unsubscribe',
            'teams.list',
            'teams.find',
            'teammates.list',
            'teammates.find',
            'teammates.find_by',
            'companies.list',
            'companies.find',
            'companies.find_by',
            'companies.create',
            'companies.update',
            'companies.delete',
            'companies.contacts',
            'company_properties.list',
            'company_properties.create',
            'contact_notes.list',
            'contact_notes.find',
            'contact_notes.create',
            'contact_notes.update',
            'contact_notes.delete',
            'company_notes.list',
            'company_notes.find',
            'company_notes.create',
            'company_notes.update',
            'company_notes.delete',
            'pipelines.list',
            'pipelines.find',
            'pipelines.create',
            'pipelines.update',
            'pipelines.delete',
            'stages.list',
            'stages.find',
            'stages.create',
            'stages.update',
            'stages.delete',
            'deals.list',
            'deals.find',
            'deals.find_by',
            'deals.create',
            'deals.update',
            'deals.delete',
            'articles.list',
            'articles.find',
            'articles.create',
            'articles.update',
            'articles.delete',
            'articles.search',
            'articles.settings',
            'collections.list',
            'collections.find',
            'collections.create',
            'collections.update',
            'collections.delete',
            'assets.upload',
            'news_centers.list',
            'news_centers.find',
            'news_items.list',
            'news_items.find',
            'news_items.create',
            'news_items.update',
            'news_items.delete',
            'ecommerce.stores.list',
            'ecommerce.stores.find',
            'ecommerce.stores.create',
            'ecommerce.stores.update',
            'ecommerce.customers.find',
            'ecommerce.customers.create',
            'ecommerce.customers.update',
            'ecommerce.orders.create',
            'ecommerce.orders.update',
            'ecommerce.products.find',
            'ecommerce.products.create',
            'ecommerce.products.update',
            'ecommerce.variants.find',
            'ecommerce.variants.create',
            'ecommerce.variants.update',
            'ecommerce.categories.find',
            'ecommerce.categories.create',
            'ecommerce.categories.update',
            'ecommerce.carts.create',
            'ecommerce.carts.delete',
        ];
        $articleRedirectOperations = [
            'article_redirects.list',
            'article_redirects.find',
            'article_redirects.create',
            'article_redirects.update',
            'article_redirects.delete',
        ];
        $collectionContentOperations = [
            'collections.contents',
            'collections.update_contents',
            'help_center.contents',
            'help_center.update_contents',
        ];
        $ticketReadOperations = [
            'ticket_types.list',
            'ticket_types.find',
            'ticket_states.list',
            'tickets.list',
            'tickets.find',
        ];
        $ticketSearchOperations = [
            'tickets.search',
        ];
        $ticketWriteOperations = [
            'tickets.create',
            'conversations.convert_to_ticket',
            'tickets.update',
        ];
        $ticketPrivateOperations = [
            'tickets.messages',
            'tickets.add_note',
            'tickets.assign',
            'tickets.change_status',
        ];
        $ticketLinkOperations = [
            'tickets.link',
            'tickets.unlink',
            'tickets.share',
            'tickets.delete',
        ];
        $ideaOperations = [
            'ideas.list',
            'ideas.find',
            'ideas.create',
            'ideas.update',
            'ideas.status_preview',
            'ideas.change_status',
        ];
        $ideaIssueOperations = [
            'idea_issues.list',
            'idea_issues.search',
            'idea_issues.create',
        ];
        $ideaIssueSyncOperations = [
            'idea_issues.update',
            'idea_issues.refresh',
            'idea_issues.status_event',
            'idea_issues.unlink',
        ];
        $insightsOperations = [
            'insights.list',
            'insights.find',
            'insights.create',
            'insights.update',
            'insights.extract',
            'insights.extraction',
        ];
        $boardRoadmapOperations = [
            'boards.list',
            'boards.find',
            'roadmap.list',
            'roadmap.find',
        ];
        $postOperations = [
            'posts.list',
            'posts.find',
            'posts.create',
            'posts.update',
        ];
        $postPublicationOperations = [
            'posts.preview',
            'posts.publish',
            'posts.unpublish',
            'posts.status_preview',
            'posts.change_status',
        ];
        $newsPreviewOperations = [
            'news_items.shipping_preview',
        ];
        $expectedOperations = array_merge(
            $baseOperations,
            $articleRedirectOperations,
            $collectionContentOperations,
            $ticketReadOperations,
            $ticketSearchOperations,
            $ticketWriteOperations,
            $ticketPrivateOperations,
            $ticketLinkOperations,
            $ideaOperations,
            $ideaIssueOperations,
            $ideaIssueSyncOperations,
            $insightsOperations,
            $boardRoadmapOperations,
            $postOperations,
            $postPublicationOperations,
            $newsPreviewOperations
        );
        $articleRedirectCases = [
            'RES-311',
            'RES-312',
            'RES-313',
            'RES-314',
            'RES-315',
            'RES-316',
            'RES-317',
            'RES-318',
            'RES-319',
            'RES-320',
        ];
        $collectionContentCases = [
            'RES-321',
            'RES-322',
            'RES-323',
            'RES-324',
            'RES-325',
            'RES-326',
            'RES-327',
            'RES-328',
        ];
        $ticketReadCases = [
            'RES-329',
            'RES-330',
            'RES-331',
            'RES-332',
            'RES-333',
            'RES-334',
            'RES-335',
            'RES-336',
            'RES-337',
            'RES-338',
        ];
        $ticketSearchCases = [
            'RES-339',
            'RES-340',
        ];
        $ticketWriteCases = [
            'RES-341',
            'RES-342',
            'RES-343',
            'RES-344',
            'RES-345',
            'RES-346',
        ];
        $ticketPrivateCases = [
            'RES-347',
            'RES-348',
            'RES-349',
            'RES-350',
            'RES-351',
            'RES-352',
            'RES-353',
            'RES-354',
        ];
        $ticketLinkCases = [
            'RES-355',
            'RES-356',
            'RES-357',
            'RES-358',
            'RES-359',
            'RES-360',
            'RES-361',
            'RES-362',
        ];
        $ideaCases = [
            'RES-363',
            'RES-364',
            'RES-365',
            'RES-366',
            'RES-367',
            'RES-368',
            'RES-369',
            'RES-370',
            'RES-371',
            'RES-372',
            'RES-373',
            'RES-374',
        ];
        $ideaIssueCases = [
            'RES-375',
            'RES-376',
            'RES-377',
            'RES-378',
            'RES-379',
            'RES-380',
        ];
        $ideaIssueSyncCases = [
            'RES-381',
            'RES-382',
            'RES-383',
            'RES-384',
            'RES-385',
            'RES-386',
            'RES-387',
            'RES-388',
        ];
        $insightsCases = [
            'RES-389',
            'RES-390',
            'RES-391',
            'RES-392',
            'RES-393',
            'RES-394',
            'RES-395',
            'RES-396',
            'RES-397',
            'RES-398',
            'RES-399',
            'RES-400',
        ];
        $boardRoadmapCases = [
            'RES-401',
            'RES-402',
            'RES-403',
            'RES-404',
            'RES-405',
            'RES-406',
            'RES-407',
            'RES-408',
        ];
        $postCases = [
            'RES-409',
            'RES-410',
            'RES-411',
            'RES-412',
            'RES-413',
            'RES-414',
            'RES-415',
            'RES-416',
        ];
        $postPublicationCases = [
            'RES-417',
            'RES-418',
            'RES-419',
            'RES-420',
            'RES-421',
            'RES-422',
            'RES-423',
            'RES-424',
            'RES-425',
            'RES-426',
        ];
        $newsPreviewCases = [
            'RES-427',
            'RES-428',
        ];
        $expectedCases = array_merge(
            array_map(static fn (int $number): string => sprintf('CORE-%03d', $number), range(1, 132)),
            array_map(static fn (int $number): string => sprintf('RES-%03d', $number), range(1, 310)),
            $articleRedirectCases,
            $collectionContentCases,
            $ticketReadCases,
            $ticketSearchCases,
            $ticketWriteCases,
            $ticketPrivateCases,
            $ticketLinkCases,
            $ideaCases,
            $ideaIssueCases,
            $ideaIssueSyncCases,
            $insightsCases,
            $boardRoadmapCases,
            $postCases,
            $postPublicationCases,
            $newsPreviewCases
        );

        self::assertCount(189, $manifest['operations']);
        self::assertSame($expectedOperations, $manifest['operations']);
        self::assertCount(560, $manifest['cases']);
        self::assertSame($expectedCases, $manifest['cases']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $manifest['contract_sha256']);

        $contractPath = dirname(__DIR__, 3) . '/docs/sdk/contract.md';
        if (is_file($contractPath)) {
            $contract = Contract::parseFile($contractPath);
            self::assertSame($contract['operations'], $manifest['operations']);
            self::assertSame($contract['cases'], $manifest['cases']);
            self::assertSame($contract['sha256'], $manifest['contract_sha256']);
        }
    }

    public function testPassingFixtureWithStaticPublicCallReferences(): void
    {
        $fixture = $this->createFixture([
            'operations' => [
                'client.token_info',
                'contacts.list',
                'contacts.find_by',
                'subscription_types.subscribe',
                'ecommerce.stores.list',
                'contact_notes.list',
            ],
            'cases' => ['CORE-001', 'RES-001', 'RES-002', 'RES-003', 'RES-004', 'RES-005'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                [
                    'name' => 'testRES_001_contacts_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->list();",
                ],
                [
                    'name' => 'testRES_002_contacts_find_by',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->findBy('a@example.com');",
                ],
                [
                    'name' => 'testRES_003_subscription_subscribe',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->subscriptionTypes->subscribe(5);",
                ],
                [
                    'name' => 'testRES_004_ecommerce_stores_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ecommerce->stores->list();",
                ],
                [
                    'name' => 'testRES_005_contact_notes_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$notes = \$client->contactNotes;\n\$notes->list();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check passed: 6/6 operations callable, 6/6 operations covered (callable and exercised), 6/6 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'Gaps: 0 missing callable operations, 0 untested callable operations, 0 missing cases, 0 stale test IDs, 0 manifest drift issues, 0 operation mapping errors.',
            $stdout
        );
    }

    public function testExplicitMappingToActualExecutedMethodNameCoversOperation(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info', 'contacts.list'],
            'cases' => ['CORE-001', 'RES-001'],
            'operation_tests' => ['contacts.list' => ['Gist\\Api\\Tests\\FixtureTest::testRES_001_mapped']],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                ['name' => 'testRES_001_mapped', 'code' => '$value = 1;'],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check passed: 2/2 operations callable, 2/2 operations covered (callable and exercised), 2/2 cases covered.',
            $stdout
        );
    }

    public function testSkippedAndFailedTestsDoNotSatisfyCasesOrOperations(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['contacts.list'],
            'cases' => ['RES-001', 'RES-002'],
            'tests' => [
                [
                    'name' => 'testRES_001_list_skipped',
                    'skipped' => true,
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->list();",
                ],
                [
                    'name' => 'testRES_002_list_failed',
                    'failed' => true,
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->list();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 0/1 operations covered (callable and exercised), 0/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Untested callable operations (1):', $stdout);
        self::assertStringContainsString("\n  contacts.list\n", $stdout);
        self::assertStringContainsString('Missing executed cases (2):', $stdout);
        self::assertStringContainsString("\n  RES-001\n", $stdout);
        self::assertStringContainsString("\n  RES-002\n", $stdout);
    }

    public function testMissingCaseAbsentFromJunitReportFails(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001', 'CORE-002'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  CORE-002\n", $stdout);
    }

    public function testMissingResourceAndMethodAreReportedNotClaimedAsCovered(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info', 'contacts.list', 'contacts.find_by', 'companies.create'],
            'cases' => ['CORE-001', 'RES-001', 'RES-002', 'RES-003'],
            'callable' => ['client.token_info', 'contacts.list'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                [
                    'name' => 'testRES_001_contacts_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->list();",
                ],
                [
                    'name' => 'testRES_002_contacts_find_by',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->contacts->findBy('a@example.com');",
                ],
                [
                    'name' => 'testRES_003_companies_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->companies->create();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 2/4 operations callable, 2/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing callable operations (2):', $stdout);
        self::assertStringContainsString(
            'contacts.find_by: method Gist\Api\Resources\Contacts::findBy() is missing',
            $stdout
        );
        self::assertStringContainsString(
            'companies.create: Resource class Gist\Api\Resources\Companies is not available',
            $stdout
        );
    }

    public function testDeliberateMissingMappingLeavesOperationUntested(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info', 'contacts.list'],
            'cases' => ['CORE-001', 'RES-001'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                [
                    'name' => 'testRES_001_lists_nothing_else',
                    'code' => '$value = 1;',
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 2/2 operations callable, 1/2 operations covered (callable and exercised), 2/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Untested callable operations (1):', $stdout);
        self::assertStringContainsString("\n  contacts.list\n", $stdout);
    }

    public function testStaleTestIdInJunitFails(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                ['name' => 'testCORE_999_stale_case', 'code' => '$value = 1;'],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Stale test IDs (1):', $stdout);
        self::assertStringContainsString('CORE-999: testCORE_999_stale_case', $stdout);
    }

    public function testExplicitMappingToSkippedAndUnknownTargetsFailsWithoutCoverage(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info', 'contacts.list'],
            'cases' => ['CORE-001', 'RES-001'],
            'operation_tests' => [
                'contacts.list' => ['FixtureTest::testRES_001_skipped'],
                'contacts.ghost' => ['testCORE_001_token_info'],
            ],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                ['name' => 'testRES_001_skipped', 'skipped' => true, 'code' => '$value = 1;'],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Operation mapping errors (2):', $stdout);
        self::assertStringContainsString(
            'operation_tests[contacts.list] references test "FixtureTest::testRES_001_skipped" that is not executed',
            $stdout
        );
        self::assertStringContainsString('operation_tests maps unknown operation "contacts.ghost"', $stdout);
        self::assertStringContainsString('Untested callable operations (1):', $stdout);
        self::assertStringContainsString("\n  contacts.list\n", $stdout);
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-001\n", $stdout);
    }

    public function testContractArgumentMatchesManifestAndDetectsStaleIdsAndHashDrift(): void
    {
        $matching = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001'],
            'withContract' => true,
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($matching);
        self::assertSame(0, $exit, $stdout . $stderr);

        $stale = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001', 'CORE-002'],
            'contract_cases' => ['CORE-001'],
            'withContract' => true,
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
                ['name' => 'testCORE_002_stale', 'code' => '$value = 1;'],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($stale);
        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Manifest drift (1):', $stdout);
        self::assertStringContainsString('Stale manifest case IDs not in contract: CORE-002', $stdout);

        $driftedHash = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001'],
            'withContract' => true,
            'hash' => '0000000000000000000000000000000000000000000000000000000000000000',
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($driftedHash);
        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Manifest contract_sha256 is stale; regenerate it from the contract', $stdout);
    }

    public function testContractArgumentRejectsManifestThatOmitsContractOperationsOrCases(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001'],
            'contract_operations' => ['client.token_info', 'contacts.list'],
            'contract_cases' => ['CORE-001', 'CORE-002'],
            'withContract' => true,
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($fixture);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString('Manifest drift (2):', $stdout);
        self::assertStringContainsString('Contract operations missing from manifest: contacts.list', $stdout);
        self::assertStringContainsString('Contract cases missing from manifest: CORE-002', $stdout);
    }

    public function testMissingArticleRedirectMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'article_redirects.list',
                'article_redirects.find',
                'article_redirects.create',
                'article_redirects.update',
                'article_redirects.delete',
            ],
            'callable' => [
                'article_redirects.list',
                'article_redirects.find',
                'article_redirects.create',
                'article_redirects.delete',
            ],
            'cases' => ['RES-311', 'RES-313', 'RES-315', 'RES-317', 'RES-319'],
            'tests' => [
                [
                    'name' => 'testRES_311_article_redirects_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->list();",
                ],
                [
                    'name' => 'testRES_313_article_redirects_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->find(8);",
                ],
                [
                    'name' => 'testRES_315_article_redirects_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->create();",
                ],
                [
                    'name' => 'testRES_317_article_redirects_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->update(8);",
                ],
                [
                    'name' => 'testRES_319_article_redirects_delete',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->delete(8);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 4/5 operations callable, 4/5 operations covered (callable and exercised), 5/5 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'article_redirects.update: method Gist\\Api\\Resources\\ArticleRedirects::update() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['article_redirects.delete'],
            'cases' => ['RES-319', 'RES-320'],
            'tests' => [
                [
                    'name' => 'testRES_319_article_redirects_delete',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->articleRedirects->delete(8);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-320\n", $stdout);
    }

    public function testMissingCollectionContentMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'collections.contents',
                'collections.update_contents',
                'help_center.contents',
                'help_center.update_contents',
            ],
            'callable' => [
                'collections.contents',
                'collections.update_contents',
                'help_center.contents',
            ],
            'cases' => ['RES-321', 'RES-323', 'RES-325', 'RES-327'],
            'tests' => [
                [
                    'name' => 'testRES_321_collections_contents',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->collections->contents('42');",
                ],
                [
                    'name' => 'testRES_323_collections_update_contents',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->collections->updateContents('42');",
                ],
                [
                    'name' => 'testRES_325_help_center_contents',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->helpCenter->contents();",
                ],
                [
                    'name' => 'testRES_327_help_center_update_contents',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->helpCenter->updateContents();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'help_center.update_contents: method Gist\\Api\\Resources\\HelpCenter::updateContents() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['collections.contents'],
            'cases' => ['RES-321', 'RES-322'],
            'tests' => [
                [
                    'name' => 'testRES_321_collections_contents',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->collections->contents('42');",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-322\n", $stdout);
    }

    public function testMissingTicketTypeStateAndReadMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'ticket_types.list',
                'ticket_types.find',
                'ticket_states.list',
                'tickets.list',
                'tickets.find',
            ],
            'callable' => [
                'ticket_types.list',
                'ticket_states.list',
                'tickets.list',
                'tickets.find',
            ],
            'cases' => ['RES-329', 'RES-331', 'RES-333', 'RES-335', 'RES-337'],
            'tests' => [
                [
                    'name' => 'testRES_329_ticket_types_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ticketTypes->list();",
                ],
                [
                    'name' => 'testRES_331_ticket_types_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ticketTypes->find(7);",
                ],
                [
                    'name' => 'testRES_333_ticket_states_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ticketStates->list();",
                ],
                [
                    'name' => 'testRES_335_tickets_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->tickets->list();",
                ],
                [
                    'name' => 'testRES_337_tickets_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->tickets->find(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 4/5 operations callable, 4/5 operations covered (callable and exercised), 5/5 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'ticket_types.find: method Gist\\Api\\Resources\\TicketTypes::find() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['tickets.find'],
            'cases' => ['RES-337', 'RES-338'],
            'tests' => [
                [
                    'name' => 'testRES_337_tickets_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->tickets->find(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-338\n", $stdout);
    }

    public function testMissingTicketSearchMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['tickets.list', 'tickets.search'],
            'callable' => ['tickets.list'],
            'cases' => ['RES-335', 'RES-339'],
            'tests' => [
                [
                    'name' => 'testRES_335_tickets_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->list();",
                ],
                [
                    'name' => 'testRES_339_tickets_search',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->search();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/2 operations callable, 1/2 operations covered (callable and exercised), 2/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'tickets.search: method Gist\\Api\\Resources\\Tickets::search() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['tickets.search'],
            'cases' => ['RES-339', 'RES-340'],
            'tests' => [
                [
                    'name' => 'testRES_339_tickets_search',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->search();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-340\n", $stdout);
    }

    public function testMissingTicketWriteMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['tickets.create', 'conversations.find', 'conversations.convert_to_ticket', 'tickets.update'],
            'callable' => ['tickets.create', 'conversations.find', 'tickets.update'],
            'cases' => ['RES-341', 'RES-101', 'RES-343', 'RES-345'],
            'tests' => [
                [
                    'name' => 'testRES_341_tickets_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->create();",
                ],
                [
                    'name' => 'testRES_101_conversations_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->conversations->find(42);",
                ],
                [
                    'name' => 'testRES_343_conversations_convert_to_ticket',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->conversations->convertToTicket(42);",
                ],
                [
                    'name' => 'testRES_345_tickets_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->update(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'conversations.convert_to_ticket: method Gist\\Api\\Resources\\Conversations::convertToTicket() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['tickets.create'],
            'cases' => ['RES-341', 'RES-342'],
            'tests' => [
                [
                    'name' => 'testRES_341_tickets_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->create();",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-342\n", $stdout);
    }

    public function testMissingTicketPrivateActivityMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['tickets.messages', 'tickets.add_note', 'tickets.assign', 'tickets.change_status'],
            'callable' => ['tickets.messages', 'tickets.add_note', 'tickets.change_status'],
            'cases' => ['RES-347', 'RES-349', 'RES-351', 'RES-353'],
            'tests' => [
                [
                    'name' => 'testRES_347_tickets_messages',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->messages(7);",
                ],
                [
                    'name' => 'testRES_349_tickets_add_note',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->addNote(7);",
                ],
                [
                    'name' => 'testRES_351_tickets_assign',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->assign(7);",
                ],
                [
                    'name' => 'testRES_353_tickets_change_status',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->changeStatus(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'tickets.assign: method Gist\\Api\\Resources\\Tickets::assign() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['tickets.assign'],
            'cases' => ['RES-351', 'RES-352'],
            'tests' => [
                [
                    'name' => 'testRES_351_tickets_assign',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->assign(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-352\n", $stdout);
    }

    public function testMissingTicketLinkShareAndDeleteMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['tickets.link', 'tickets.unlink', 'tickets.share', 'tickets.delete'],
            'callable' => ['tickets.link', 'tickets.unlink', 'tickets.delete'],
            'cases' => ['RES-355', 'RES-357', 'RES-359', 'RES-361'],
            'tests' => [
                [
                    'name' => 'testRES_355_tickets_link',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->link(7);",
                ],
                [
                    'name' => 'testRES_357_tickets_unlink',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->unlink(7);",
                ],
                [
                    'name' => 'testRES_359_tickets_share',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->share(7);",
                ],
                [
                    'name' => 'testRES_361_tickets_delete',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->delete(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'tickets.share: method Gist\\Api\\Resources\\Tickets::share() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['tickets.delete'],
            'cases' => ['RES-361', 'RES-362'],
            'tests' => [
                [
                    'name' => 'testRES_361_tickets_delete',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tickets->delete(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-362\n", $stdout);
    }

    public function testMissingIdeasMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'ideas.list',
                'ideas.find',
                'ideas.create',
                'ideas.update',
                'ideas.status_preview',
                'ideas.change_status',
            ],
            'callable' => [
                'ideas.list',
                'ideas.find',
                'ideas.create',
                'ideas.update',
                'ideas.change_status',
            ],
            'cases' => ['RES-363', 'RES-365', 'RES-367', 'RES-369', 'RES-371', 'RES-373'],
            'tests' => [
                [
                    'name' => 'testRES_363_ideas_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->list();",
                ],
                [
                    'name' => 'testRES_365_ideas_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->find(42);",
                ],
                [
                    'name' => 'testRES_367_ideas_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->create();",
                ],
                [
                    'name' => 'testRES_369_ideas_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->update(42);",
                ],
                [
                    'name' => 'testRES_371_ideas_status_preview',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->statusPreview(42);",
                ],
                [
                    'name' => 'testRES_373_ideas_change_status',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->changeStatus(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 5/6 operations callable, 5/6 operations covered (callable and exercised), 6/6 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'ideas.status_preview: method Gist\\Api\\Resources\\Ideas::statusPreview() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['ideas.change_status'],
            'cases' => ['RES-373', 'RES-374'],
            'tests' => [
                [
                    'name' => 'testRES_373_ideas_change_status',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideas->changeStatus(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-374\n", $stdout);
    }

    public function testMissingIdeaIssuesMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['idea_issues.list', 'idea_issues.search', 'idea_issues.create'],
            'callable' => ['idea_issues.list', 'idea_issues.search'],
            'cases' => ['RES-375', 'RES-377', 'RES-379'],
            'tests' => [
                [
                    'name' => 'testRES_375_idea_issues_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->ideaIssues->list(42);",
                ],
                [
                    'name' => 'testRES_377_idea_issues_search',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->search(42);",
                ],
                [
                    'name' => 'testRES_379_idea_issues_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->create(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 2/3 operations callable, 2/3 operations covered (callable and exercised), 3/3 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'idea_issues.create: method Gist\\Api\\Resources\\IdeaIssues::create() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['idea_issues.search'],
            'cases' => ['RES-377', 'RES-378'],
            'tests' => [
                [
                    'name' => 'testRES_377_idea_issues_search',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->search(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-378\n", $stdout);
    }

    public function testMissingIdeaIssueSyncMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'idea_issues.update',
                'idea_issues.refresh',
                'idea_issues.status_event',
                'idea_issues.unlink',
            ],
            'callable' => ['idea_issues.update', 'idea_issues.refresh', 'idea_issues.unlink'],
            'cases' => ['RES-381', 'RES-383', 'RES-385', 'RES-387'],
            'tests' => [
                [
                    'name' => 'testRES_381_idea_issues_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->update(42, 7);",
                ],
                [
                    'name' => 'testRES_383_idea_issues_refresh',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->refresh(42, 7);",
                ],
                [
                    'name' => 'testRES_385_idea_issues_status_event',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->statusEvent(42, 7);",
                ],
                [
                    'name' => 'testRES_387_idea_issues_unlink',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->unlink(42, 7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'idea_issues.status_event: method Gist\\Api\\Resources\\IdeaIssues::statusEvent() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['idea_issues.status_event'],
            'cases' => ['RES-385', 'RES-386'],
            'tests' => [
                [
                    'name' => 'testRES_385_idea_issues_status_event',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->ideaIssues->statusEvent(42, 7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-386\n", $stdout);
    }

    public function testMissingInsightsMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['insights.list', 'insights.find', 'insights.create', 'insights.update'],
            'callable' => ['insights.list', 'insights.find', 'insights.create'],
            'cases' => ['RES-389', 'RES-391', 'RES-393', 'RES-395'],
            'tests' => [
                [
                    'name' => 'testRES_389_insights_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->list();",
                ],
                [
                    'name' => 'testRES_391_insights_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->find(42);",
                ],
                [
                    'name' => 'testRES_393_insights_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->create();",
                ],
                [
                    'name' => 'testRES_395_insights_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->update(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 3/4 operations callable, 3/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'insights.update: method Gist\\Api\\Resources\\Insights::update() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['insights.update'],
            'cases' => ['RES-395', 'RES-396'],
            'tests' => [
                [
                    'name' => 'testRES_395_insights_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->update(42);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-396\n", $stdout);
    }

    public function testMissingInsightExtractionMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['insights.extract', 'insights.extraction'],
            'callable' => ['insights.extract'],
            'cases' => ['RES-397', 'RES-399'],
            'tests' => [
                [
                    'name' => 'testRES_397_insights_extract',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->extract();",
                ],
                [
                    'name' => 'testRES_399_insights_extraction',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->extraction('interview-42');",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/2 operations callable, 1/2 operations covered (callable and exercised), 2/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'insights.extraction: method Gist\\Api\\Resources\\Insights::extraction() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['insights.extraction'],
            'cases' => ['RES-399', 'RES-400'],
            'tests' => [
                [
                    'name' => 'testRES_399_insights_extraction',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->insights->extraction('interview-42');",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-400\n", $stdout);
    }

    public function testMissingBoardOrRoadmapMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['boards.list', 'boards.find', 'roadmap.list', 'roadmap.find'],
            'callable' => ['boards.list', 'roadmap.list'],
            'cases' => ['RES-401', 'RES-403', 'RES-405', 'RES-407'],
            'tests' => [
                [
                    'name' => 'testRES_401_boards_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->boards->list();",
                ],
                [
                    'name' => 'testRES_403_boards_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->boards->find(3);",
                ],
                [
                    'name' => 'testRES_405_roadmap_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->roadmap->list();",
                ],
                [
                    'name' => 'testRES_407_roadmap_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->roadmap->find(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 2/4 operations callable, 2/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'boards.find: method Gist\\Api\\Resources\\Boards::find() is missing',
            $stdout
        );
        self::assertStringContainsString(
            'roadmap.find: method Gist\\Api\\Resources\\Roadmap::find() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['roadmap.find'],
            'cases' => ['RES-407', 'RES-408'],
            'tests' => [
                [
                    'name' => 'testRES_407_roadmap_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->roadmap->find(7);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-408\n", $stdout);
    }

    public function testMissingPostsMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['posts.list', 'posts.find', 'posts.create', 'posts.update'],
            'callable' => ['posts.list', 'posts.update'],
            'cases' => ['RES-409', 'RES-411', 'RES-413', 'RES-415'],
            'tests' => [
                [
                    'name' => 'testRES_409_posts_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->list();",
                ],
                [
                    'name' => 'testRES_411_posts_find',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->find(7);",
                ],
                [
                    'name' => 'testRES_413_posts_create',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->create(idea_id: 42);",
                ],
                [
                    'name' => 'testRES_415_posts_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->update(7, ['title' => 'Draft']);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 2/4 operations callable, 2/4 operations covered (callable and exercised), 4/4 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'posts.find: method Gist\\Api\\Resources\\Posts::find() is missing',
            $stdout
        );
        self::assertStringContainsString(
            'posts.create: method Gist\\Api\\Resources\\Posts::create() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['posts.update'],
            'cases' => ['RES-415', 'RES-416'],
            'tests' => [
                [
                    'name' => 'testRES_415_posts_update',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->update(7, ['title' => 'Draft']);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-416\n", $stdout);
    }

    public function testMissingPostPublicationMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => [
                'posts.preview',
                'posts.publish',
                'posts.unpublish',
                'posts.status_preview',
                'posts.change_status',
            ],
            'callable' => [
                'posts.preview',
                'posts.publish',
                'posts.unpublish',
                'posts.change_status',
            ],
            'cases' => ['RES-417', 'RES-419', 'RES-421', 'RES-423', 'RES-425'],
            'tests' => [
                [
                    'name' => 'testRES_417_posts_preview',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->preview(7);",
                ],
                [
                    'name' => 'testRES_419_posts_publish',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->publish(7);",
                ],
                [
                    'name' => 'testRES_421_posts_unpublish',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->unpublish(8);",
                ],
                [
                    'name' => 'testRES_423_posts_status_preview',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->statusPreview(8);",
                ],
                [
                    'name' => 'testRES_425_posts_change_status',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->changeStatus(8);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 4/5 operations callable, 4/5 operations covered (callable and exercised), 5/5 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'posts.status_preview: method Gist\\Api\\Resources\\Posts::statusPreview() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['posts.change_status'],
            'cases' => ['RES-425', 'RES-426'],
            'tests' => [
                [
                    'name' => 'testRES_425_posts_change_status',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->posts->changeStatus(8);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-426\n", $stdout);
    }

    public function testMissingNewsShippingPreviewMethodOrCasesFailsParity(): void
    {
        $missingMethod = $this->createFixture([
            'operations' => ['news_items.list', 'news_items.shipping_preview'],
            'callable' => ['news_items.list'],
            'cases' => ['RES-427', 'RES-428'],
            'tests' => [
                [
                    'name' => 'testRES_427_news_items_shipping_preview',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->newsItems->shippingPreview(3, ['idea_ids' => [42, 57]]);",
                ],
                [
                    'name' => 'testRES_428_news_items_list',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->newsItems->list(3);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingMethod);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/2 operations callable, 1/2 operations covered (callable and exercised), 2/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString(
            'news_items.shipping_preview: method Gist\\Api\\Resources\\NewsItems::shippingPreview() is missing',
            $stdout
        );

        $missingCases = $this->createFixture([
            'operations' => ['news_items.shipping_preview'],
            'cases' => ['RES-427', 'RES-428'],
            'tests' => [
                [
                    'name' => 'testRES_427_news_items_shipping_preview',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n"
                        . "\$client->newsItems->shippingPreview(3, ['idea_ids' => [42, 57]]);",
                ],
            ],
        ]);

        [$exit, $stdout, $stderr] = $this->runParity($missingCases);

        self::assertNotSame(0, $exit, $stdout . $stderr);
        self::assertStringContainsString(
            'Parity check failed: 1/1 operations callable, 1/1 operations covered (callable and exercised), 1/2 cases covered.',
            $stdout
        );
        self::assertStringContainsString('Missing executed cases (1):', $stdout);
        self::assertStringContainsString("\n  RES-428\n", $stdout);
    }

    public function testInvalidAndMissingJunitReportsFailClearly(): void
    {
        $fixture = $this->createFixture([
            'operations' => ['client.token_info'],
            'cases' => ['CORE-001'],
            'tests' => [
                [
                    'name' => 'testCORE_001_token_info',
                    'code' => "\$client = new \\Gist\\Api\\Client('tok');\n\$client->tokenInfo();",
                ],
            ],
        ]);

        file_put_contents($fixture['junit'], '<testsuites>');
        [$exit, $stdout, $stderr] = $this->runParity($fixture);
        self::assertNotSame(0, $exit);
        self::assertStringContainsString('JUnit report is not valid XML', $stderr);

        unlink($fixture['junit']);
        [$exit, $stdout, $stderr] = $this->runParity($fixture);
        self::assertNotSame(0, $exit);
        self::assertStringContainsString('JUnit report not found:', $stderr);
    }

    /**
     * @param array{
     *     operations: list<string>,
     *     cases: list<string>,
     *     callable?: list<string>,
     *     tests?: list<array{name: string, code?: string, skipped?: bool, failed?: bool, assertions?: int}>,
     *     operation_tests?: array<string, list<string>|string>,
     *     withContract?: bool,
     *     contract_operations?: list<string>,
     *     contract_cases?: list<string>,
     *     hash?: string
     * } $options
     * @return array{root: string, manifest: string, junit: string, contract: ?string}
     */
    private function createFixture(array $options): array
    {
        $root = $this->tempDir . '/fixture-' . bin2hex(random_bytes(4));
        mkdir($root, 0777, true);
        $callable = $options['callable'] ?? $options['operations'];
        $tests = $options['tests'] ?? [];

        $contractPath = null;
        $hash = $options['hash'] ?? null;
        if (($options['withContract'] ?? false) === true) {
            $contractOperations = $options['contract_operations'] ?? $options['operations'];
            $contractCases = $options['contract_cases'] ?? $options['cases'];
            $contractContents = $this->contractMarkdown($contractOperations, $contractCases);
            $contractPath = $root . '/contract.md';
            file_put_contents($contractPath, $contractContents);
            if ($hash === null) {
                $hash = hash('sha256', $contractContents);
            }
        }

        $this->writeSource($root, $options['operations'], $callable);
        $sourcePath = $root . '/tests/FixtureTest.php';
        mkdir($root . '/tests', 0777, true);
        file_put_contents($sourcePath, $this->testSource($tests));
        $junitPath = $root . '/build/junit.xml';
        mkdir(dirname($junitPath), 0777, true);
        file_put_contents($junitPath, $this->junitXml($tests, $sourcePath));

        $manifestPath = $root . '/manifest.json';
        $operationTests = $options['operation_tests'] ?? [];
        $manifest = [
            'contract_sha256' => $hash,
            'operations' => $options['operations'],
            'cases' => $options['cases'],
            'operation_tests' => (object) $operationTests,
        ];
        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return [
            'root' => $root,
            'manifest' => $manifestPath,
            'junit' => $junitPath,
            'contract' => $contractPath,
        ];
    }

    /**
     * @param list<string> $operations
     * @param list<string> $cases
     */
    private function contractMarkdown(array $operations, array $cases): string
    {
        $lines = [
            '# Fixture contract',
            '',
            '## Operation inventory',
            '',
            '| Operation | Verb |',
            '| --- | --- |',
        ];
        foreach ($operations as $operation) {
            $lines[] = '| ' . $operation . ' | GET |';
        }
        $lines[] = '';
        $lines[] = '## Named behavioural cases';
        $lines[] = '';
        $lines[] = '### Shared client cases';
        $lines[] = '';
        $lines[] = '| Case ID | Behaviour |';
        $lines[] = '| --- | --- |';
        foreach ($cases as $caseId) {
            $lines[] = '| ' . $caseId . ' | fixture |';
        }
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $operations
     * @param list<string> $callable
     */
    private function writeSource(string $root, array $operations, array $callable): void
    {
        $clientMethods = [];
        $rootClasses = [];
        $rootMethods = [];
        $ecommerceClasses = [];
        $ecommerceMethods = [];
        $callableLookup = array_fill_keys($callable, true);

        foreach ($operations as $operation) {
            $parts = explode('.', $operation);
            if (count($parts) === 2 && $parts[0] === 'client') {
                if (isset($callableLookup[$operation])) {
                    $clientMethods[$this->camel($parts[1])] = true;
                }
                continue;
            }
            if (count($parts) === 2) {
                $reader = $this->camel($parts[0]);
                $class = $this->pascal($parts[0]);
                $rootClasses[$reader] = $class;
                if (isset($callableLookup[$operation])) {
                    $rootMethods[$class][$this->camel($parts[1])] = true;
                    $rootMethods[$class]['__exists'] = true;
                }
                continue;
            }
            if (count($parts) === 3 && $parts[0] === 'ecommerce') {
                $reader = $this->camel($parts[1]);
                $class = $this->pascal($parts[1]);
                $ecommerceClasses[$reader] = $class;
                if (isset($callableLookup[$operation])) {
                    $ecommerceMethods[$class][$this->camel($parts[2])] = true;
                    $ecommerceMethods[$class]['__exists'] = true;
                }
            }
        }

        foreach ($rootMethods as $class => $methods) {
            unset($methods['__exists']);
            $this->writeResourceClass(
                $root . '/src/Resources/' . $class . '.php',
                'Gist\\Api\\Resources',
                $class,
                array_keys($methods)
            );
        }
        if ($ecommerceClasses !== []) {
            foreach ($ecommerceMethods as $class => $methods) {
                unset($methods['__exists']);
                $this->writeResourceClass(
                    $root . '/src/Resources/Ecommerce/' . $class . '.php',
                    'Gist\\Api\\Resources\\Ecommerce',
                    $class,
                    array_keys($methods)
                );
            }
            $arms = [];
            foreach ($ecommerceClasses as $reader => $class) {
                if (isset($ecommerceMethods[$class]) && $ecommerceMethods[$class] !== []) {
                    $arms[] = "            '" . $reader . "' => new \\Gist\\Api\\Resources\\Ecommerce\\" . $class . '(),';
                } else {
                    $arms[] = "            '" . $reader . "' => throw new \\LogicException('Resource class Gist\\\\Api\\\\Resources\\\\Ecommerce\\\\" . $class . " is not available'),";
                }
            }
            $content = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Gist\\Api\\Resources;\n\nfinal class Ecommerce\n{\n"
                . "    public function __get(string \$name): mixed\n    {\n        return match (\$name) {\n"
                . implode("\n", $arms) . "\n"
                . "            default => throw new \\Error('Undefined property: ' . \$name),\n"
                . "        };\n    }\n}\n";
            if (!is_dir($root . '/src/Resources')) {
                mkdir($root . '/src/Resources', 0777, true);
            }
            file_put_contents($root . '/src/Resources/Ecommerce.php', $content);
        }

        $clientArms = [];
        if ($rootClasses !== []) {
            foreach ($rootClasses as $reader => $class) {
                if (isset($rootMethods[$class]) && $rootMethods[$class] !== []) {
                    $clientArms[] = "            '" . $reader . "' => new \\Gist\\Api\\Resources\\" . $class . '(),';
                } else {
                    $clientArms[] = "            '" . $reader . "' => throw new \\LogicException('Resource class Gist\\\\Api\\\\Resources\\\\" . $class . " is not available'),";
                }
            }
        }
        if ($ecommerceClasses !== []) {
            $clientArms[] = "            'ecommerce' => new \\Gist\\Api\\Resources\\Ecommerce(),";
        }
        $clientCode = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Gist\\Api;\n\nfinal class Client\n{\n"
            . "    public function __construct(string \$accessToken = 'tok')\n    {\n    }\n";
        if (isset($clientMethods['tokenInfo'])) {
            $clientCode .= "\n    public function tokenInfo(): mixed\n    {\n        return [];\n    }\n";
        }
        if ($clientArms !== []) {
            $clientCode .= "\n    public function __get(string \$name): mixed\n    {\n        return match (\$name) {\n"
                . implode("\n", $clientArms) . "\n"
                . "            default => throw new \\Error('Undefined property: ' . \$name),\n"
                . "        };\n    }\n";
        }
        $clientCode .= "}\n";
        if (!is_dir($root . '/src')) {
            mkdir($root . '/src', 0777, true);
        }
        file_put_contents($root . '/src/Client.php', $clientCode);
    }

    /**
     * @param list<string> $methods
     */
    private function writeResourceClass(string $path, string $namespace, string $class, array $methods): void
    {
        $code = "<?php\n\ndeclare(strict_types=1);\n\nnamespace " . $namespace . ";\n\nfinal class " . $class . "\n{\n";
        foreach ($methods as $method) {
            $code .= "\n    public function " . $method . "(): mixed\n    {\n        return null;\n    }\n";
        }
        $code .= "}\n";
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $code);
    }

    /**
     * @param list<array{name: string, code?: string, skipped?: bool, failed?: bool, assertions?: int}> $tests
     */
    private function testSource(array $tests): string
    {
        $code = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Gist\\Api\\Tests;\n\nfinal class FixtureTest\n{\n";
        foreach ($tests as $test) {
            $body = $test['code'] ?? '';
            $code .= "\n    public function " . $test['name'] . "(): void\n    {\n        " . str_replace("\n", "\n        ", $body) . "\n    }\n";
        }
        $code .= "}\n";

        return $code;
    }

    /**
     * @param list<array{name: string, code?: string, skipped?: bool, failed?: bool, assertions?: int}> $tests
     */
    private function junitXml(array $tests, string $file): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<testsuites><testsuite name=\"Fixture\" tests=\""
            . count($tests) . "\">\n";
        foreach ($tests as $test) {
            $attributes = sprintf(
                'name="%s" class="Gist\\Api\\Tests\\FixtureTest" file="%s" assertions="%d"',
                $this->xml($test['name']),
                $this->xml($file),
                $test['assertions'] ?? 1
            );
            if (($test['skipped'] ?? false) === true) {
                $xml .= '  <testcase ' . $attributes . '><skipped/></testcase>' . "\n";
            } elseif (($test['failed'] ?? false) === true) {
                $xml .= '  <testcase ' . $attributes . '><failure message="failed">failed</failure></testcase>' . "\n";
            } else {
                $xml .= '  <testcase ' . $attributes . '/>' . "\n";
            }
        }
        $xml .= "</testsuite></testsuites>\n";

        return $xml;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * @param array{root: string, manifest: string, junit: string, contract: ?string} $fixture
     * @return array{0: int, 1: string, 2: string}
     */
    private function runParity(array $fixture): array
    {
        $command = [
            PHP_BINARY,
            dirname(__DIR__, 2) . '/scripts/parity.php',
            '--root=' . $fixture['root'],
            '--manifest=' . $fixture['manifest'],
            '--junit=' . $fixture['junit'],
        ];
        if ($fixture['contract'] !== null) {
            $command[] = $fixture['contract'];
        }
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [$exit, $stdout === false ? '' : $stdout, $stderr === false ? '' : $stderr];
    }

    private function camel(string $snake): string
    {
        $parts = explode('_', $snake);
        $first = array_shift($parts);

        return $first . implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));
    }

    private function pascal(string $snake): string
    {
        return str_replace(' ', '', ucwords(str_replace('_', ' ', $snake)));
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
