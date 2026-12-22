<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `RemovalRequest.status` (OpenAPI spec v1.11.0).
 */
enum RemovalRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
