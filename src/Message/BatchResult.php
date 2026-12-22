<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Internal\Data;
use SenderTR\Response\Warning;

/**
 * The result of one message of POST /send/batch: `BatchResultAccepted`
 * (success true, with the SendAccepted fields) or `BatchResultRejected`
 * (success false, with the Error fields).
 */
final readonly class BatchResult
{
    /**
     * @param int                         $index        position of the message in the request
     * @param array<string, list<string>> $errors       field errors of a rejected message (the `fields` object of the
     *                                                  result; `errors` is read when `fields` is absent)
     * @param array<string, mixed>        $raw
     * @param list<Warning>               $warnings     ignored fields and unapplied options of this message
     */
    public function __construct(
        public int $index,
        public bool $success,
        public ?string $id = null,
        public ?string $messageId = null,
        public ?string $status = null,
        public ?string $priority = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public ?\DateTimeImmutable $sendAt = null,
        public ?string $error = null,
        public ?string $message = null,
        public array $errors = [],
        public array $raw = [],
        public array $warnings = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $fields = Data::map($data, 'fields');
        $errors = [];
        foreach (($fields !== null && !array_is_list($fields) ? $fields : Data::map($data, 'errors')) ?? [] as $field => $messages) {
            $messages = \is_string($messages) ? [$messages] : $messages;
            if (\is_array($messages)) {
                $errors[$field] = array_values(array_filter($messages, \is_string(...)));
            }
        }

        return new self(
            index: Data::int($data, 'index') ?? 0,
            success: Data::bool($data, 'success') ?? false,
            id: Data::string($data, 'id'),
            messageId: Data::string($data, 'message_id'),
            status: Data::string($data, 'status'),
            priority: Data::string($data, 'priority'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            sendAt: Data::dateTime($data, 'send_at'),
            error: Data::string($data, 'error'),
            message: Data::string($data, 'message'),
            errors: $errors,
            raw: Data::stringKeys($data),
            warnings: Warning::listFrom($data),
        );
    }
}
