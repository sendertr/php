<?php

declare(strict_types=1);

namespace SenderTR\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * A PSR-3 logger that records every entry (compatible with psr/log 1, 2 and 3).
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    /**
     * @param mixed        $level
     * @param mixed        $message
     * @param array<mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => \is_string($message) || $message instanceof \Stringable ? (string) $message : '',
            'context' => $context,
        ];
    }

    public function dump(): string
    {
        return print_r($this->records, true) . var_export($this->records, true) . json_encode($this->records);
    }
}
