<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Campaign.message_type` (OpenAPI spec v1.11.0).
 */
enum MessageType: string
{
    case Marketing = 'marketing';
    case Transactional = 'transactional';
    case System = 'system';
}
