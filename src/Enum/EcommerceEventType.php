<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `EcommerceEvent.event` (OpenAPI spec v1.11.0).
 */
enum EcommerceEventType: string
{
    case OrderCreated = 'order.created';
    case OrderCompleted = 'order.completed';
    case CartAbandoned = 'cart.abandoned';
    case CustomerCreated = 'customer.created';
}
