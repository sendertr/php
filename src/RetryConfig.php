<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\InvalidArgumentException;

/**
 * Retry settings of a profile. Retries are disabled by default
 * (`maxAttempts` = 1, i.e. a single attempt).
 */
final readonly class RetryConfig
{
    public const int DEFAULT_MAX_ATTEMPTS = 1;

    /**
     * @param int $maxAttempts total number of attempts per logical call, including the first one
     */
    public function __construct(
        public int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS,
    ) {
        if ($maxAttempts < 1) {
            throw new InvalidArgumentException(\sprintf('retry.max_attempts must be at least 1, %d given.', $maxAttempts));
        }
    }

    /**
     * Reads the `retry` section of a profile configuration (`max_attempts`).
     *
     * @param array<mixed> $config
     */
    public static function fromArray(array $config): self
    {
        if (!\array_key_exists('max_attempts', $config) || $config['max_attempts'] === null) {
            return new self();
        }

        $maxAttempts = $config['max_attempts'];

        if (\is_string($maxAttempts) && preg_match('/^\d+$/', $maxAttempts) === 1) {
            $maxAttempts = (int) $maxAttempts;
        }

        if (!\is_int($maxAttempts)) {
            throw new InvalidArgumentException('retry.max_attempts must be an integer.');
        }

        return new self($maxAttempts);
    }

    public function enabled(): bool
    {
        return $this->maxAttempts > 1;
    }
}
