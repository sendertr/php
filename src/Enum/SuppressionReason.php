<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Suppression.reason` and of the `reason` filter of GET /suppressions (OpenAPI spec v1.11.0).
 */
enum SuppressionReason: string
{
    case HardBounce = 'hard_bounce';
    /** An imported address that is not valid. */
    case Invalid = 'invalid';
    case Complaint = 'complaint';
    case Manual = 'manual';
    case Unsubscribe = 'unsubscribe';
    case MailboxFull = 'mailbox_full';
    case NoMx = 'no_mx';
}
