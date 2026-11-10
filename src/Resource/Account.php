<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Transport;
use SenderTR\Response\Result;

/**
 * The account behind the API key: GET /me.
 */
final class Account
{
    /**
     * @internal use Client::account()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /me.
     */
    public function me(): Result
    {
        $response = $this->transport->get('/me');

        return new Result($response->payload, $response->status, $response->requestId);
    }
}
