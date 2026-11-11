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
        );
    }
}
