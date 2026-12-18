<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Resources\Notes;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotesTest extends TestCase
{
    public function testRES_233_contact_notes_list_requests_contact_notes_with_query_params_as_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'notes' => [['id' => 1, 'body' => 'Called']],
            'pages' => (object) [],
        ]);

        $page = $client->contactNotes->list(5, ['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'body' => 'Called']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes?page=2&per_page=10', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_234_contact_notes_list_rejects_null_and_dot_contact_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->contactNotes->list(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is required', $exception->getMessage());
        }
        try {
            $client->contactNotes->list('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_235_contact_notes_find_fetches_contact_note_and_unwraps_note_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 9, 'body' => 'Called']]);

        $result = $client->contactNotes->find(5, 9);

        self::assertSame(['id' => 9, 'body' => 'Called'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes/9', $request->url);
    }

    public function testRES_236_contact_notes_find_rejects_null_and_dot_contact_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [[null, 9], 'contact_id is required'],
            [['.', 9], 'contact_id is invalid'],
            [[5, null], 'id is required'],
            [[5, '.'], 'id is invalid'],
        ];
        foreach ($cases as [$arguments, $message]) {
            try {
                $client->contactNotes->find(...$arguments);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_237_contact_notes_create_posts_keyword_attributes_and_unwraps_note_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['note' => ['id' => 9, 'body' => 'Called']]);

        $result = $client->contactNotes->create(5, body: 'Called');

        self::assertSame(['id' => 9, 'body' => 'Called'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes', $request->url);
        self::assertSame('{"body":"Called"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_238_contact_notes_create_rejects_null_and_dot_contact_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->contactNotes->create(null, body: 'Called');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is required', $exception->getMessage());
        }
        try {
            $client->contactNotes->create('.', body: 'Called');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_239_contact_notes_update_patches_attributes_and_unwraps_note_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 9, 'body' => 'Updated']]);

        $result = $client->contactNotes->update(5, 9, body: 'Updated');

        self::assertSame(['id' => 9, 'body' => 'Updated'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes/9', $request->url);
        self::assertSame('{"body":"Updated"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_240_contact_notes_update_rejects_null_and_dot_contact_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [null, 9, 'contact_id is required'],
            ['.', 9, 'contact_id is invalid'],
            [5, null, 'id is required'],
            [5, '.', 'id is invalid'],
        ];
        foreach ($cases as [$contactId, $id, $message]) {
            try {
                $client->contactNotes->update($contactId, $id, body: 'Updated');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_241_contact_notes_delete_deletes_contact_note_and_unwraps_note_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 9, 'deleted' => true]]);

        $result = $client->contactNotes->delete(5, 9);

        self::assertSame(['id' => 9, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes/9', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_242_contact_notes_delete_rejects_null_and_dot_contact_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [null, 9, 'contact_id is required'],
            ['.', 9, 'contact_id is invalid'],
            [5, null, 'id is required'],
            [5, '.', 'id is invalid'],
        ];
        foreach ($cases as [$contactId, $id, $message]) {
            try {
                $client->contactNotes->delete($contactId, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_243_company_notes_list_requests_company_notes_under_company_path_as_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'notes' => [['id' => 2, 'body' => 'Renewal']],
            'pages' => (object) [],
        ]);

        $page = $client->companyNotes->list(7, ['page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 2, 'body' => 'Renewal']], $page->toArray());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies/7/notes?page=2', $request->url);
    }

    public function testRES_244_company_notes_create_creates_company_note_and_unwraps_note_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['note' => ['id' => 2, 'body' => 'Renewal']]);

        $result = $client->companyNotes->create(7, body: 'Renewal');

        self::assertSame(['id' => 2, 'body' => 'Renewal'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/companies/7/notes', $request->url);
        self::assertSame('{"body":"Renewal"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_245_company_notes_list_names_parent_argument_company_id_in_validation_errors(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->companyNotes->list(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('company_id is required', $exception->getMessage());
        }
        try {
            $client->companyNotes->list('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('company_id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_246_contact_notes_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->contactNotes->create(5, body: 'Called');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testOP_company_notes_find(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 2, 'body' => 'Renewal']]);

        $result = $client->companyNotes->find(7, 2);

        self::assertSame(['id' => 2, 'body' => 'Renewal'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('GET', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/companies/7/notes/2', $http->lastRequest()->url);
    }

    public function testOP_company_notes_update(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 2, 'body' => 'Renewal updated']]);

        $result = $client->companyNotes->update(7, 2, body: 'Renewal updated');

        self::assertSame(['id' => 2, 'body' => 'Renewal updated'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/companies/7/notes/2', $request->url);
        self::assertSame('{"body":"Renewal updated"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testOP_company_notes_delete(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['note' => ['id' => 2, 'deleted' => true]]);

        $result = $client->companyNotes->delete(7, 2);

        self::assertSame(['id' => 2, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/companies/7/notes/2', $request->url);
        self::assertNull($request->body);
    }

    public function testOP_company_notes_find_validates_parent_and_note_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach ([[null, 'required'], ['.', 'invalid']] as [$invalid, $reason]) {
            foreach (['list', 'create', 'find', 'update', 'delete'] as $method) {
                $takesNoteId = in_array($method, ['find', 'update', 'delete'], true);
                $cases = ['company_id' => $takesNoteId ? [$invalid, 2] : [$invalid]];
                if ($takesNoteId) {
                    $cases['id'] = [7, $invalid];
                }
                foreach ($cases as $field => $args) {
                    try {
                        $client->companyNotes->{$method}(...$args);
                        self::fail("Missing validation for $method $field");
                    } catch (InvalidArgumentException $exception) {
                        self::assertSame("$field is $reason", $exception->getMessage());
                    }
                }
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testOP_contact_notes_list_follows_next_page_and_keeps_notes_key(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'notes' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/contacts/5/notes?page=2'],
        ]);
        $http->json(200, ['notes' => [['id' => 2]], 'pages' => (object) []]);

        $page = $client->contactNotes->list(5, ['page' => 1]);

        self::assertTrue($page->hasNextPage());
        $next = $page->nextPage();
        self::assertNotNull($next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $http->requestCount());
        self::assertSame('GET', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/contacts/5/notes?page=2', $http->lastRequest()->url);
    }

    public function testOP_contact_notes_create_merges_attributes_kwargs_and_preserves_inputs(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['note' => ['id' => 9]]);
        $attrs = ['body' => 'Original', 'updated_by_id' => null];

        $result = $client->contactNotes->create(5, $attrs, body: 'Updated');

        self::assertSame(['id' => 9], $result);
        self::assertSame(
            '{"body":"Updated","updated_by_id":null}',
            $http->lastRequest()->body,
        );
        self::assertSame(['body' => 'Original', 'updated_by_id' => null], $attrs);
    }

    public function testNotesReadersBindParentPathsAndAreBuiltOnce(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $contactNotes = $client->contactNotes;
        $companyNotes = $client->companyNotes;

        self::assertInstanceOf(Notes::class, $contactNotes);
        self::assertInstanceOf(Notes::class, $companyNotes);
        self::assertSame($contactNotes, $client->contactNotes);
        self::assertSame($companyNotes, $client->companyNotes);
        self::assertNotSame($contactNotes, $companyNotes);
        self::assertSame(0, $http->requestCount());
    }

    public function testSuccessfulStatusWithMissingMarkerRaisesForEveryOperation(): void
    {
        $client = new TestClient();
        foreach (['contactNotes', 'companyNotes'] as $resource) {
            foreach (['list', 'find', 'create', 'update', 'delete'] as $method) {
                $args = [7];
                if (in_array($method, ['find', 'update', 'delete'], true)) {
                    $args[] = 2;
                }
                $client->http->json(200, ['errors' => ['invalid']]);
                try {
                    $client->{$resource}->{$method}(...$args);
                    self::fail("Missing error check for $resource $method");
                } catch (\Gist\Api\UnprocessableEntityError $error) {
                    self::assertSame(200, $error->status);
                    self::assertSame('invalid', $error->getMessage());
                }
            }
        }
    }
}
