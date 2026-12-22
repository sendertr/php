<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Suppression.source`: what put the address on the list (OpenAPI spec v1.11.0).
 */
enum SuppressionSource: string
{
    /** A delivery result (bounce). */
    case Sending = 'gonderim';
    case Complaint = 'sikayet';
    case Unsubscribe = 'abonelik';
    /** The İYS refusal list. */
    case Iys = 'iys';
    /** The mail-server (MX) check. */
    case Mx = 'mx';
    case Import = 'ice_aktarma';
    /** The SenderTR team. */
    case Admin = 'yonetici';
    /** The customer panel. */
    case Customer = 'musteri';
    case Api = 'api';
}
