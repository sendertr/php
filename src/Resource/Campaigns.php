<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Campaigns: GET/POST /campaigns.
 */
final class Campaigns
{
    /**
     * @internal use Client::campaigns()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /campaigns.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/campaigns', [], Paginator::identity());
    }

    /**
     * POST /campaigns: creates a draft campaign. The spec documents no request body; the
     * payload is sent as given.
     *
     * @param array<string, mixed> $payload
     */
    public function createDraft(array $payload): Result
    {
        $response = $this->transport->send('POST', '/campaigns', body: $payload);

        return new Result($response->payload, $response->status, $response->requestId);
    }
}
