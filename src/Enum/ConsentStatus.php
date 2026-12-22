<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Contact.consent_status` (OpenAPI spec v1.11.0).
 */
enum ConsentStatus: string
{
    case Granted = 'onay';
    case Refused = 'ret';
    case Unknown = 'bilinmiyor';
}
