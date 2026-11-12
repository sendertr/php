<?php

declare(strict_types=1);

namespace SenderTR\Internal;

/**
 * Lenient readers for decoded API payloads: a value of the wrong type is
 * treated as absent instead of failing.
 *
 * @internal
 */
final class Data
{
    /**
     * @param array<mixed> $data
     */
    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (\is_string($value)) {
            return $value;
        }

        return \is_int($value) || \is_float($value) ? (string) $value : null;
    }

    /**
     * @param array<mixed> $data
     */
    public static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param array<mixed> $data
     */
    public static function float(array $data, string $key): ?float
    {
        $value = $data[$key] ?? null;

        return \is_int($value) || \is_float($value) ? (float) $value : null;
    }

    /**
     * @param array<mixed> $data
     */
    public static function bool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;

        return \is_bool($value) ? $value : null;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>|null
     */
    public static function stringList(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            return null;
        }

        $result = [];
        foreach ($value as $item) {
            if (\is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<int>|null
     */
    public static function intList(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            return null;
        }

        $result = [];
        foreach ($value as $item) {
            if (\is_int($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * The object items of a list field, each mapped with $map; non-object items are skipped.
     *
     * @template T
     *
     * @param array<mixed>                       $data
     * @param \Closure(array<string, mixed>): T  $map
     *
     * @return list<T>
     */
    public static function objects(array $data, string $key, \Closure $map): array
    {
        $value = $data[$key] ?? null;

        if (!\is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (\is_array($item)) {
                $result[] = $map(self::stringKeys($item));
            }
        }

        return $result;
    }

    /**
     * A nested object field mapped with $map, or null when absent.
     *
     * @template T
     *
     * @param array<mixed>                       $data
     * @param \Closure(array<string, mixed>): T  $map
     *
     * @return T|null
     */
    public static function object(array $data, string $key, \Closure $map): mixed
    {
        $value = $data[$key] ?? null;

        return \is_array($value) ? $map(self::stringKeys($value)) : null;
    }

    /**
     * An object-or-list field kept as it is.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>|null
     */
    public static function array(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return \is_array($value) ? $value : null;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, mixed>|null
     */
    public static function map(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return \is_array($value) ? self::stringKeys($value) : null;
    }

    /**
     * @param array<mixed> $data
     */
    public static function dateTime(array $data, string $key): ?\DateTimeImmutable
    {
        $value = self::string($data, $key);

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<string, mixed>
     */
    public static function stringKeys(array $value): array
    {
        $result = [];
        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }
}
