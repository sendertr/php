<?php

declare(strict_types=1);

namespace SenderTR\Message;

/**
 * The outcome of Messages::sendToRecipients() (the multiple-recipient rule):
 * either one POST /send response, or the POST /send/batch responses of a
 * split send, one per chunk of at most 500 recipients.
 */
final readonly class SendOutcome
{
    /**
     * @param list<BatchResponse> $batches
     */
    private function __construct(
        public ?SendResponse $response,
        public array $batches,
    ) {}

    public static function single(SendResponse $response): self
    {
        return new self($response, []);
    }

    /**
     * @param list<BatchResponse> $batches
     */
    public static function split(array $batches): self
    {
        return new self(null, $batches);
    }

    /**
     * True when the message was split into one message per recipient.
     */
    public function isSplit(): bool
    {
        return $this->response === null;
    }

    /**
     * The number of rejected messages across every batch (0 for a single send).
     */
    public function rejectedCount(): int
    {
        return array_sum(array_map(static fn(BatchResponse $batch): int => $batch->rejected, $this->batches));
    }
}
