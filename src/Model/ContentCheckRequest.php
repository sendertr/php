<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Validate;

/**
 * Request body of POST /check/content (the `ContentCheckRequest` schema):
 * subject plus html or text. Nothing is sent and no credit is used.
 */
final readonly class ContentCheckRequest
{
    public function __construct(
        public string $subject,
        public ?string $html = null,
        public ?string $text = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        public ?string $to = null,
    ) {
        Validate::nonEmpty($subject, 'The subject');
        if ($html === null && $text === null) {
            throw new InvalidArgumentException('A content check needs "html" or "text".');
        }
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return Validate::withoutNulls([
            'subject' => $this->subject,
            'html' => $this->html,
            'text' => $this->text,
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'reply_to' => $this->replyTo,
            'to' => $this->to,
        ]);
    }
}
