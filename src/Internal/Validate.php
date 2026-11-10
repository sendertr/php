<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\InvalidArgumentException;

/**
 * Strict validators for configuration and request values. Every failure throws
 * InvalidArgumentException before any request is sent.
 *
 * @internal
 */
final class Validate
{
    public const int IDEMPOTENCY_KEY_MAX_LENGTH = 128;

    public static function idempotencyKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        if (\strlen($key) > self::IDEMPOTENCY_KEY_MAX_LENGTH) {
            throw new InvalidArgumentException(\sprintf(
                'The Idempotency-Key must be at most %d characters long, %d given.',
                self::IDEMPOTENCY_KEY_MAX_LENGTH,
                \strlen($key),
            ));
        }

        if (preg_match('/^[\x21-\x7E](?:[\x20-\x7E]*[\x21-\x7E])?$/', $key) !== 1) {
            throw new InvalidArgumentException(
                'The Idempotency-Key must be a non-empty string of printable ASCII characters without leading or trailing spaces.',
            );
        }

        return $key;
    }

    public static function nonEmpty(string $value, string $what): string
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException(\sprintf('%s must not be empty.', $what));
        }

        return $value;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    public static function stringList(array $values, string $what): array
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException(\sprintf('%s must be a list of strings.', $what));
        }

        foreach ($values as $value) {
            if (!\is_string($value)) {
                throw new InvalidArgumentException(\sprintf('%s must be a list of strings.', $what));
            }
        }

        /** @var list<string> $values */
        return $values;
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, string>
     */
    public static function stringMap(array $values, string $what): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            if (!\is_string($key) || !\is_string($value)) {
                throw new InvalidArgumentException(\sprintf('%s must be an object whose keys and values are strings.', $what));
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, mixed>
     */
    public static function map(array $values, string $what): array
    {
        if ($values !== [] && array_is_list($values)) {
            throw new InvalidArgumentException(\sprintf('%s must be an object (associative array), not a list.', $what));
        }

        return Data::stringKeys($values);
    }
}
