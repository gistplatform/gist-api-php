<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;
use InvalidArgumentException;
use TypeError;

final class Contacts extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/contacts', $params, 'contacts');
    }

    public function find(mixed $id): mixed
    {
        $contactId = $this->requireId($id);

        return $this->httpGet($this->path('contacts', $contactId), null, 'contact');
    }

    public function findBy(mixed $email = null, mixed $userId = null): mixed
    {
        $query = $this->lookupQuery($email, $userId);

        return $this->httpGet('/contacts', $query, 'contact');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('custom_properties', $body) && $body['custom_properties'] === []) {
            $body['custom_properties'] = (object) [];
        }

        return $this->httpPost('/contacts', $body, 'contact');
    }

    public function delete(mixed $id): mixed
    {
        $contactId = $this->requireId($id);

        return $this->httpDelete($this->path('contacts', $contactId), null, null, 'contact');
    }

    public function deleteBy(mixed $email = null, mixed $userId = null): mixed
    {
        $query = $this->lookupQuery($email, $userId);

        return $this->httpDelete('/contacts', $query, null, 'contact');
    }

    public function batchCreate(mixed $contacts): mixed
    {
        if (!is_array($contacts)) {
            throw new TypeError('contacts must be an array');
        }
        if (!array_is_list($contacts)) {
            throw new InvalidArgumentException('contacts must be an array');
        }
        $prepared = [];
        foreach ($contacts as $contact) {
            if (
                is_array($contact)
                && array_key_exists('custom_properties', $contact)
                && $contact['custom_properties'] === []
            ) {
                $copy = $contact;
                $copy['custom_properties'] = (object) [];
                $prepared[] = $copy;
            } else {
                $prepared[] = $contact;
            }
        }

        return $this->httpPost('/contacts/batch', ['contacts' => $prepared], null, 'batch_id');
    }

    public function batchStatus(mixed $batchId): mixed
    {
        $id = $this->requireId($batchId, 'batch_id');

        return $this->httpGet($this->path('contacts', 'batch', $id));
    }

    public function companies(mixed $contactId): Page
    {
        $id = $this->requireId($contactId, 'contact_id');

        return $this->listAt($this->path('contacts', $id, 'companies'), null, 'companies');
    }

    public function addCompany(mixed $contactId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($contactId, 'contact_id');
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPost($this->path('contacts', $id, 'companies'), $body, 'company');
    }

    public function removeCompany(mixed $contactId, mixed $companyId): mixed
    {
        $contact = $this->requireId($contactId, 'contact_id');
        $company = $this->requireId($companyId, 'company_id');

        return $this->httpDelete(
            $this->path('contacts', $contact, 'companies', $company),
            null,
            null,
            'company',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function lookupQuery(mixed $email, mixed $userId): array
    {
        if ($email !== null && !is_string($email)) {
            throw new TypeError('email must be a string');
        }

        return $this->requireExactlyOne(
            ['email' => $email, 'user_id' => $userId],
            ['email', 'user_id'],
        );
    }
}
