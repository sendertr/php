<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `MessageEvent.event` (OpenAPI spec v1.11.0).
 */
enum MessageEventType: string
{
    case Queued = 'queued';
    case Scheduled = 'scheduled';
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
    case Opened = 'opened';
    case Clicked = 'clicked';
    case Rerouted = 'rerouted';
    case Held = 'held';
    case Approved = 'approved';
}
