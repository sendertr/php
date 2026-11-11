<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\CampaignStatus;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Campaign;
use SenderTR\Model\CampaignRequest;
use SenderTR\Response\Page;

/**
 * Campaigns (abilities `campaigns:read`, `campaigns:write`): GET/POST
 * /campaigns, GET /campaigns/{id}.
 */
final class Campaigns
{
    public const int PER_PAGE_MAX = 100;

    private const array CREATE_FIELDS = [
        'name', 'subject', 'from_email', 'from_name', 'reply_to', 'html_content',
        'message_type', 'sending_domain_id', 'list_ids', 'segment_ids',
    ];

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
}
