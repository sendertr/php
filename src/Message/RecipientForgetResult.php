<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;

/**
 * The response of POST /recipients/forget (the `RecipientForgetResult` schema).
 */
final readonly class RecipientForgetResult
{
    /**
     * @param array<string, int|null> $deleted  deleted record counts by kind (delivery_logs, delivery_events, ...);
     *                                          tracking_events may be null
     * @param list<string>            $retained the kinds of records that are kept (suppression_list, traffic_logs_5651, ...)
     * @param array<string, mixed>    $raw
     * @param int                     $anonymized    records of the last 48 hours whose address, subject and metadata
     *                                               were deleted at once; counted in $deleted['delivery_logs']
     * @param int                     $reviewPending messages waiting for a content review (kept until the decision,
     *                                               at most 30 days)
     * @param list<string>            $notProcessedForRestrictedKey record kinds a domain-restricted key does not process
     */
    public function __construct(
        public ?bool $success,
        public ?string $email,
        public array $deleted,
        public int $skippedInProgress,
        public ?bool $suppressed,
        public array $retained,
        public ?string $message,
        public ?string $requestId = null,
        public array $raw = [],
        public int $anonymized = 0,
        public int $reviewPending = 0,
        public array $notProcessedForRestrictedKey = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        $deleted = [];
        foreach (Data::map($data, 'deleted') ?? [] as $kind => $count) {
            $deleted[$kind] = \is_int($count) ? $count : null;
        }

        return new self(
            success: Data::bool($data, 'success'),
            email: Data::string($data, 'email'),
            deleted: $deleted,
            skippedInProgress: Data::int($data, 'skipped_in_progress') ?? 0,
            suppressed: Data::bool($data, 'suppressed'),
            retained: Data::stringList($data, 'retained') ?? [],
            message: Data::string($data, 'message'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            anonymized: Data::int($data, 'anonymized') ?? 0,
            reviewPending: Data::int($data, 'review_pending') ?? 0,
            notProcessedForRestrictedKey: Data::stringList($data, 'not_processed_for_restricted_key') ?? [],
        );
    }
}
