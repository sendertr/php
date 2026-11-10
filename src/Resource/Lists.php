<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Contact lists: GET/POST /lists.
 */
final class Lists
{
    /**
     * @internal use Client::lists()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /lists.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/lists', [], Paginator::identity());
    }

    /**
     * POST /lists: creates a list. The spec documents no request body; the
     * payload is sent as given.
     *
     * @param array<string, mixed> $payload
     */
    public function create(array $payload): Result
    {
        $response = $this->transport->send('POST', '/lists', body: $payload);

        return new Result($response->payload, $response->status, $response->requestId);
    }
}
