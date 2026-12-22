<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `VerificationResult.result` (OpenAPI spec v1.11.0).
 */
enum VerificationStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Risky = 'risky';
    case Disposable = 'disposable';
    case CatchAll = 'catch_all';
    case SpamTrap = 'spam_trap';
    /** A registered electronic mail (KEP) address, which normal e-mail cannot reach. */
    case Kep = 'kep';
    case Unknown = 'unknown';
}
