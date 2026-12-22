<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Event types of webhook subscriptions (`WebhookSubscription.events`, `WebhookEvent.event`, GET /webhooks/sample) (OpenAPI spec v1.11.0).
 */
enum WebhookEventType: string
{
    case Delivered = 'delivered';
    case Bounced = 'bounced';
    case Opened = 'opened';
    case Clicked = 'clicked';
    case Unsubscribed = 'unsubscribed';
    case Complained = 'complained';
    case Expired = 'expired';
    case Deferred = 'deferred';
    case Failed = 'failed';
    case DomainVerified = 'domain.verified';
}
