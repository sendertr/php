<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\InvalidArgumentException;

/**
 * @internal
 */
final class Json
{
    public static function encode(mixed $value): string
    {
        try {
            return json_encode(
                $value,
                \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('The request body cannot be encoded as JSON: ' . $e->getMessage());
        }
    }

    /**
     * Decodes a response body. Returns null for an empty body.
     *
     * @throws \JsonException
     */
    public static function decode(string $body): mixed
    {
        if (trim($body) === '') {
            return null;
        }

        return json_decode($body, true, 512, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
    }

    /**
     * Ensures that a map is encoded as a JSON object even when it is empty.
     *
     * @param array<mixed> $map
     *
     * @return array<mixed>|\stdClass
     */
    public static function object(array $map): array|\stdClass
    {
        return $map === [] ? new \stdClass() : $map;
    }
}
