<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Message.status` and of the `status` filter of GET /messages (OpenAPI spec v1.11.0).
 */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Deferred = 'deferred';
    case Bounced = 'bounced';
    case Failed = 'failed';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Complained = 'complained';
}
