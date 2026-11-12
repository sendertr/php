<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;

/**
 * The response of POST /send/batch (the `BatchResponse` schema). The API
 * answers 200 even when some messages are rejected: check $rejected or each
 * result.
 */
final readonly class BatchResponse
{
    /**
     * @param list<BatchResult>    $results one per message, in request order
     * @param array<string, mixed> $raw
     * @param bool                 $replayed true when the API replayed an earlier response for the same Idempotency-Key
     */
    public function __construct(
        public int $accepted,
        public int $rejected,
        public array $results,
        public ?string $requestId = null,
        public array $raw = [],
        public bool $replayed = false,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            accepted: Data::int($data, 'accepted') ?? 0,
            rejected: Data::int($data, 'rejected') ?? 0,
            results: Data::objects($data, 'results', BatchResult::fromArray(...)),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            replayed: $replayed,
        );
    }

    /**
     * @return list<BatchResult>
     */
    public function rejectedResults(): array
    {
        return array_values(array_filter($this->results, static fn(BatchResult $result): bool => !$result->success));
    }
}
