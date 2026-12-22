<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Contact.status` and of the `status` filter of GET /contacts (OpenAPI spec v1.11.0).
 */
enum ContactStatus: string
{
    case Active = 'active';
    case Unsubscribed = 'unsubscribed';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Suppressed = 'suppressed';
}
