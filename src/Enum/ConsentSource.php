<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `consent_source` in contact request bodies (OpenAPI spec v1.11.0).
 */
enum ConsentSource: string
{
    case Form = 'form';
    case Api = 'api';
    case Import = 'import';
    case Iys = 'iys';
    case Manual = 'manual';
}
