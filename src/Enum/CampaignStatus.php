<?php

declare(strict_types=1);

namespace SenderTR\Enum;

/**
 * Values of `Campaign.status` and of the `status` filter of GET /campaigns (OpenAPI spec v1.11.0).
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Scheduled = 'scheduled';
    case Queued = 'queued';
    case Sending = 'sending';
    case Paused = 'paused';
    case Stopped = 'stopped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
