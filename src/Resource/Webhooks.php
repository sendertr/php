<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Webhook subscriptions: GET/POST /webhooks. Signature verification is not documented in spec v1.1.0 and is not implemented.
 */
final class Webhooks
{
    /**
     * @internal use Client::webhooks()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /webhooks.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/webhooks', [], Paginator::identity());
    }

    /**
     * POST /webhooks: creates a subscription. The secret is returned only once, in this response. The spec documents no request body; the
     * payload is sent as given.
     *
     * @param array<string, mixed> $payload
     */
    public function create(array $payload): Result
    {
        $response = $this->transport->send('POST', '/webhooks', body: $payload);

        return new Result($response->payload, $response->status, $response->requestId);
    }
}
