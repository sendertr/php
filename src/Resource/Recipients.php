<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Message\RecipientForgetResult;

/**
 * Recipient data (ability `send`): POST /recipients/forget.
 */
final class Recipients
{
    /**
     * @internal use Client::recipients()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * POST /recipients/forget: deletes the transactional records of one
     * recipient (for users who deleted their account). The suppression list,
     * the traffic logs kept for 2 years under Law No. 5651, sending decisions
     * and the Contacts record are kept; messages still being delivered are
     * skipped. The address is sent in the body, never in the URL.
     */
    public function forget(string $email): RecipientForgetResult
    {
        $response = $this->transport->send('POST', '/recipients/forget', body: ['email' => Validate::nonEmpty($email, 'The e-mail address')]);

        return RecipientForgetResult::fromArray($response->object('POST /recipients/forget'), $response->requestId);
    }
}
