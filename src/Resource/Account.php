<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Transport;
use SenderTR\Model\Account as AccountModel;

/**
 * The account behind the API key: GET /me. Needs no ability, so it doubles as
 * a connection test.
 */
final class Account
{
    /**
     * @internal use Client::account()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /me: the account, its credit packages, verified sending domains and
     * the key's abilities.
     */
    public function me(): AccountModel
    {
        $response = $this->transport->get('/me');

        return AccountModel::fromArray($response->data('GET /me'), $response->requestId);
    }
}
