<?php

declare(strict_types=1);

namespace SenderTR\Exception;

/**
 * An argument, configuration value or header value is invalid. Thrown before
 * any request is sent.
 */
class InvalidArgumentException extends \InvalidArgumentException implements ExceptionInterface
{
    use RemovesTraceArguments;

    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->removeTraceArguments();
    }
}
