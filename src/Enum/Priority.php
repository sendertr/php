<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `SendRequest.priority` (OpenAPI spec v1.11.0).
 */
enum Priority: string
{
    case Normal = 'normal';
    case Critical = 'critical';
}
