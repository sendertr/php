<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Response\Result;

/**
 * The outcome of Messages::sendToRecipients() (the multiple-recipient rule):
 * either one POST /send response, or the POST /send/batch results of a split
 * send, one Result per chunk of at most 500 recipients.
 */
final readonly class SendOutcome
{
    /**
     * @param list<Result> $batches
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
     * @param list<Result> $batches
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
}
