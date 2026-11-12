<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * Client-side: a message has more than one To recipient, but the profile does
 * not enable `split_recipients`. The SenderTR API accepts exactly one `to`
 * address per message.
 */
class MultipleRecipientsNotSupportedException extends SenderTRException
{
    public function __construct(
        public readonly int $recipientCount,
        public readonly string $profileName,
    ) {
        parent::__construct(\sprintf(
            'The SenderTR API accepts one To recipient per message, but %d were given. '
            . 'Enable "split_recipients" on profile "%s" to send one message per recipient.',
            $recipientCount,
            $profileName,
        ));
    }
}
