<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\ContactStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Contact;
use SenderTR\Model\ContactBulkResult;
use SenderTR\Model\ContactRequest;
use SenderTR\Model\Deletion;
use SenderTR\Response\Page;
use SenderTR\Response\Warning;

/**
 * Contacts (abilities `contacts:read`, `contacts:write`): GET/POST /contacts,
 * POST /contacts/bulk, GET/PUT/DELETE /contacts/{id}.
 */
final class Contacts
{
    public const int PER_PAGE_MAX = 100;
    public const int BULK_LIMIT = 1000;

    private const array UPSERT_FIELDS = [
        'email', 'first_name', 'last_name', 'phone', 'city', 'custom_fields',
        'consent_status', 'consent_source', 'consent_at', 'consent_ref', 'list_ids',
    ];
    private const array UPDATE_FIELDS = [...self::UPSERT_FIELDS, 'status'];

    /**
     * @internal use Client::contacts()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /contacts, newest first.
     *
     * @param int|null $perPage 1 to 100 (API default 25)
     * @param int|null $page    the first page to fetch (default 1)
     *
     * @return Page<Contact>
     */
    public function list(
        ?int $listId = null,
        ContactStatus|string|null $status = null,
        ?string $search = null,
        ?int $perPage = null,
        ?int $page = null,
    ): Page {
        $query = Validate::withoutNulls([
            'list_id' => $listId,
            'status' => $status instanceof ContactStatus ? $status->value : $status,
            'search' => $search,
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/contacts', $query, static fn(array $item): Contact => Contact::fromArray($item), Validate::page($page));
    }

    /**
     * GET /contacts/{id}, with the lists the contact belongs to.
     */
    public function get(int $id): Contact
    {
        $response = $this->transport->get('/contacts/' . $id);

        return Contact::fromArray($response->data('GET /contacts/{id}'), $response->requestId);
    }

    /**
     * POST /contacts: creates the contact or updates the one with the same
     * e-mail address. Contact::$created tells which (201 or 200). Creating a
     * contact through the API is not consent: without consent_status it stays
     * `bilinmiyor`, and an opt-out is not reverted (see Contact::$warnings).
     * custom_fields is replaced, not merged. The plan's
     * contact limit applies to new contacts only (422 `contact_limit_reached`).
     *
     * @param ContactRequest|array<string, mixed> $contact
     */
    public function upsert(ContactRequest|array $contact): Contact
    {
        $response = $this->transport->send('POST', '/contacts', body: self::upsertBody($contact, 'POST /contacts'));

        return Contact::fromArray(
            $response->data('POST /contacts'),
            $response->requestId,
            $response->status === 201,
            Warning::listFrom($response->object('POST /contacts')),
        );
    }

    /**
     * POST /contacts/bulk: creates or updates up to 1,000 contacts. Each one is
     * processed on its own (failures are in ContactBulkResult::$errors) and no
     * automation is started.
     *
     * @param list<ContactRequest|array<string, mixed>> $contacts
     * @param list<int>                                 $listIds  lists every contact is added to
     */
    public function bulkUpsert(array $contacts, array $listIds = []): ContactBulkResult
    {
        if (!array_is_list($contacts)) {
            throw new InvalidArgumentException('bulkUpsert() expects a list of contacts.');
        }
        Validate::count($contacts, 1, self::BULK_LIMIT, 'POST /contacts/bulk');

        $body = ['contacts' => array_map(static fn(mixed $contact): array => self::upsertBody($contact, 'POST /contacts/bulk'), $contacts)];
        if ($listIds !== []) {
            $body = ['list_ids' => Validate::intList($listIds, 'list_ids')] + $body;
        }

        $response = $this->transport->send('POST', '/contacts/bulk', body: $body);

        return ContactBulkResult::fromArray($response->object('POST /contacts/bulk'), $response->requestId);
    }

    /**
     * PUT /contacts/{id}: changes the given fields only.
     *
     * @param ContactRequest|array<string, mixed> $contact
     */
    public function update(int $id, ContactRequest|array $contact): Contact
    {
        $body = $contact instanceof ContactRequest
            ? $contact->toUpdateArray()
            : Validate::onlyKeys(Validate::map($contact, 'The contact'), self::UPDATE_FIELDS, 'PUT /contacts/{id}');
        $response = $this->transport->send('PUT', '/contacts/' . $id, body: $body);

        return Contact::fromArray(
            $response->data('PUT /contacts/{id}'),
            $response->requestId,
            warnings: Warning::listFrom($response->object('PUT /contacts/{id}')),
        );
    }

    /**
     * DELETE /contacts/{id}.
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/contacts/' . $id);

        return Deletion::fromArray($response->object('DELETE /contacts/{id}'), $response->requestId);
    }

    /**
     * @return array<string, mixed>
     */
    private static function upsertBody(mixed $contact, string $operation): array
    {
        if ($contact instanceof ContactRequest) {
            return $contact->toUpsertArray();
        }
        if (!\is_array($contact)) {
            throw new InvalidArgumentException(\sprintf('%s expects SenderTR\Model\ContactRequest objects or arrays.', $operation));
        }

        $body = Validate::onlyKeys(Validate::map($contact, 'The contact'), self::UPSERT_FIELDS, $operation);
        if (!isset($body['email']) || !\is_string($body['email']) || $body['email'] === '') {
            throw new InvalidArgumentException(\sprintf('%s needs "email" for every contact.', $operation));
        }

        return $body;
    }
}
