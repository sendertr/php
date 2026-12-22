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
     * Template variables: the API takes flat keys with a string, number,
     * boolean or null value.
     *
     * @param array<mixed> $values
     *
     * @return array<string, string|int|float|bool|null>
     */
    public static function scalarMap(array $values, string $what): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            if (!\is_string($key) || ($value !== null && !\is_scalar($value)) || (\is_float($value) && !is_finite($value))) {
                throw new InvalidArgumentException(\sprintf(
                    '%s must be an object with string keys and string, number, boolean or null values.',
                    $what,
                ));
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

    /**
     * @param array<mixed> $values
     *
     * @return list<int>
     */
    public static function intList(array $values, string $what): array
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException(\sprintf('%s must be a list of integers.', $what));
        }

        foreach ($values as $value) {
            if (!\is_int($value)) {
                throw new InvalidArgumentException(\sprintf('%s must be a list of integers.', $what));
            }
        }

        /** @var list<int> $values */
        return $values;
    }

    /**
     * Rejects keys that the operation's request schema does not define.
     *
     * @param array<string, mixed> $values
     * @param list<string>         $allowed
     *
     * @return array<string, mixed>
     */
    public static function onlyKeys(array $values, array $allowed, string $what): array
    {
        $unknown = array_diff(array_keys($values), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException(\sprintf(
                '%s does not accept the field(s) %s; allowed: %s.',
                $what,
                implode(', ', $unknown),
                implode(', ', $allowed),
            ));
        }

        return $values;
    }

    /**
     * @param array<mixed> $values
     */
    public static function count(array $values, int $min, int $max, string $what): void
    {
        $count = \count($values);
        if ($count < $min || $count > $max) {
            throw new InvalidArgumentException(\sprintf('%s needs %d to %d item(s), %d given.', $what, $min, $max, $count));
        }
    }

    public static function perPage(?int $perPage, int $max): ?int
    {
        if ($perPage !== null && ($perPage < 1 || $perPage > $max)) {
            throw new InvalidArgumentException(\sprintf('per_page must be between 1 and %d, %d given.', $max, $perPage));
        }

        return $perPage;
    }

    public static function page(?int $page): ?int
    {
        if ($page !== null && $page < 1) {
            throw new InvalidArgumentException(\sprintf('page must be a positive integer, %d given.', $page));
        }

        return $page;
    }

    public static function date(\DateTimeInterface|string|null $value, string $name): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ($value !== null && $value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException(\sprintf('%s must be a date in Y-m-d format, "%s" given.', $name, $value));
        }

        return $value === '' ? null : $value;
    }

    /**
     * Drops null values (unset optional fields) from a request body or query.
     *
     * @template T
     *
     * @param array<string, T|null> $values
     *
     * @return array<string, T>
     */
    public static function withoutNulls(array $values): array
    {
        return array_filter($values, static fn(mixed $value): bool => $value !== null);
    }
}
