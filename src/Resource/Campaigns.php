<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\CampaignStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Campaign;
use SenderTR\Model\CampaignRequest;
use SenderTR\Model\Deletion;
use SenderTR\Response\Page;

/**
 * Campaigns (abilities `campaigns:read`, `campaigns:write`): GET/POST
 * /campaigns, GET/PUT/DELETE /campaigns/{id}.
 */
final class Campaigns
{
    public const int PER_PAGE_MAX = 100;

    private const array CREATE_FIELDS = [
        'name', 'subject', 'from_email', 'from_name', 'reply_to', 'preview_text', 'template_id', 'html_content',
        'message_type', 'sending_domain_id', 'list_ids', 'segment_ids',
    ];
    private const array UPDATE_FIELDS = self::CREATE_FIELDS;

    /**
     * @internal use Client::campaigns()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /campaigns.
     *
     * @param int|null $perPage 1 to 100 (API default 25)
     * @param int|null $page    the first page to fetch (default 1)
     *
     * @return Page<Campaign>
     */
    public function list(CampaignStatus|string|null $status = null, ?string $search = null, ?int $perPage = null, ?int $page = null): Page
    {
        $query = Validate::withoutNulls([
            'status' => $status instanceof CampaignStatus ? $status->value : $status,
            'search' => $search,
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/campaigns', $query, static fn(array $item): Campaign => Campaign::fromArray($item), Validate::page($page));
    }

    /**
     * GET /campaigns/{id}, with its stats and settings.
     */
    public function get(int $id): Campaign
    {
        $response = $this->transport->get('/campaigns/' . $id);

        return Campaign::fromArray($response->data('GET /campaigns/{id}'), $response->requestId);
    }

    /**
     * POST /campaigns: creates a draft campaign.
     *
     * @param CampaignRequest|array<string, mixed> $campaign
     */
    public function createDraft(CampaignRequest|array $campaign): Campaign
    {
        $body = $campaign instanceof CampaignRequest
            ? $campaign->toArray()
            : Validate::onlyKeys(Validate::map($campaign, 'The campaign'), self::CREATE_FIELDS, 'POST /campaigns');
        $response = $this->transport->send('POST', '/campaigns', body: $body);

        return Campaign::fromArray($response->data('POST /campaigns'), $response->requestId);
    }

    /**
     * PUT /campaigns/{id}: changes the given fields of a draft campaign. A
     * campaign that is not a draft is answered with 409 `not_draft`
     * (ConflictException).
     *
     * Only the given fields change; a null value clears reply_to, preview_text,
     * template_id or html_content. list_ids or segment_ids replace the whole
     * target (an empty list removes it). html_content given without
     * template_id unlinks the template.
     *
     * @param array<string, mixed> $changes API (snake_case) field names
     */
    public function update(int $id, array $changes): Campaign
    {
        if ($changes === []) {
            throw new InvalidArgumentException('Updating a campaign needs at least one field.');
        }
        $body = Validate::onlyKeys(Validate::map($changes, 'The campaign'), self::UPDATE_FIELDS, 'PUT /campaigns/{id}');
        $response = $this->transport->send('PUT', '/campaigns/' . $id, body: $body);

        return Campaign::fromArray($response->data('PUT /campaigns/{id}'), $response->requestId);
    }

    /**
     * DELETE /campaigns/{id}: deletes a draft campaign. A campaign that is not
     * a draft is answered with 409 `not_draft` (ConflictException).
     */
    public function delete(int $id): Deletion
    {
        $response = $this->transport->send('DELETE', '/campaigns/' . $id);

        return Deletion::fromArray($response->object('DELETE /campaigns/{id}'), $response->requestId);
    }
}
