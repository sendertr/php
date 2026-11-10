<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `MessageEvent.event` (OpenAPI spec v1.1.0).
 */
enum MessageEventType: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Deferred = 'deferred';
    case Bounced = 'bounced';
    case Expired = 'expired';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Opened = 'opened';
    case Clicked = 'clicked';
    case Complained = 'complained';
}
