<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * The HTTP client failed before a response was received (PSR-18
 * NetworkExceptionInterface or another ClientExceptionInterface).
 *
 * The original PSR-18 exception is deliberately not chained as `previous`,
 * because it references the request and therefore the X-Api-Key header. Its
 * class name and message are kept instead.
 */
class TransportException extends SenderTRException
{
    public function __construct(
        string $message,
        public readonly ?string $clientExceptionClass = null,
    ) {
        parent::__construct($message);
    }
}
