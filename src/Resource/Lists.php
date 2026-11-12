<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Deletion;
use SenderTR\Model\MailingList;
use SenderTR\Response\Page;

/**
 * Contact lists (abilities `lists:read`, `lists:write`): GET/POST /lists,
 * GET/PUT/DELETE /lists/{id}.
 */
final class Lists
{
    public const int PER_PAGE_MAX = 100;

    private const array UPDATE_FIELDS = ['name', 'description', 'is_tacir_list'];

    /**
     * @internal use Client::lists()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /lists.
     *
     * @param int|null $perPage 1 to 100 (API default 25)
     * @param int|null $page    the first page to fetch (default 1)
     *
     * @return Page<MailingList>
     */
    public function list(?string $search = null, ?int $perPage = null, ?int $page = null): Page
    {
        $query = Validate::withoutNulls([
            'search' => $search,
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/lists', $query, static fn(array $item): MailingList => MailingList::fromArray($item), Validate::page($page));
    }

    /**
     * GET /lists/{id}.
     */
    public function get(int $id): MailingList
    {
        $response = $this->transport->get('/lists/' . $id);

        return MailingList::fromArray($response->data('GET /lists/{id}'), $response->requestId);
    }

    /**
     * POST /lists (the `MailingListCreate` schema).
     *
     * @param bool|null $isTacirList marks the list as a merchant (tacir) list
     */
    public function create(string $name, ?string $description = null, ?bool $isTacirList = null): MailingList
    {
        $body = Validate::withoutNulls([
            'name' => Validate::nonEmpty($name, 'The list name'),
            'description' => $description,
            'is_tacir_list' => $isTacirList,
        ]);
        $response = $this->transport->send('POST', '/lists', body: $body);

        return MailingList::fromArray($response->data('POST /lists'), $response->requestId);
    }

    /**
     * PUT /lists/{id} (the `MailingListUpdate` schema): changes the given
     * fields only. Pass `'description' => null` to clear the description.
     *
     * @param array{name?: string, description?: string|null, is_tacir_list?: bool} $fields
     */
    public function update(int $id, array $fields): MailingList
    {
        $body = Validate::onlyKeys(Validate::map($fields, 'The list fields'), self::UPDATE_FIELDS, 'PUT /lists/{id}');
        $response = $this->transport->send('PUT', '/lists/' . $id, body: $body);

        return MailingList::fromArray($response->data('PUT /lists/{id}'), $response->requestId);
    }

    /**
     * DELETE /lists/{id}.
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/lists/' . $id);

        return Deletion::fromArray($response->object('DELETE /lists/{id}'), $response->requestId);
    }
}
