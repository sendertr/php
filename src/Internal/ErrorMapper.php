<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\AuthenticationException;
use SenderTR\Exception\ConflictException;
use SenderTR\Exception\IdempotencyInProgressException;
use SenderTR\Exception\IdempotencyKeyReusedException;
use SenderTR\Exception\InsufficientCreditException;
use SenderTR\Exception\NotFoundException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\ServerException;
use SenderTR\Exception\ValidationException;

/**
 * Maps an HTTP error status and the error body (the spec's `Error` schema:
 * `{error, message}` plus code-specific fields) to an exception.
 *
 * @internal
 */
final class ErrorMapper
{
    /**
     * @param int|null $retryAfterHeader the Retry-After response header, used when the body has no `retry_after`
     */
    public static function map(int $status, mixed $payload, ?string $requestId, ?int $retryAfterHeader = null): SenderTRException
    {
        $body = \is_array($payload) ? $payload : [];
        $errorCode = Data::string($body, 'error');
        $apiMessage = Data::string($body, 'message');
        $message = $apiMessage !== null && $apiMessage !== ''
            ? $apiMessage
            : \sprintf('The SenderTR API returned HTTP %d%s.', $status, $errorCode !== null ? ' (' . $errorCode . ')' : '');
        $details = self::details($body);

        return match (true) {
            $status === 401, $status === 403 => new AuthenticationException($message, $errorCode, $status, $requestId, null, $details),
            $status === 402 => new InsufficientCreditException($message, $errorCode, $status, $requestId, null, $details),
            $status === 404 => new NotFoundException($message, $errorCode, $status, $requestId, null, $details),
            $status === 409 && $errorCode === IdempotencyKeyReusedException::ERROR_CODE
                => new IdempotencyKeyReusedException($message, $errorCode, $status, $requestId, null, $details),
            $status === 409 && $errorCode === IdempotencyInProgressException::ERROR_CODE
                => new IdempotencyInProgressException($message, $errorCode, $status, $requestId, null, $details),
            $status === 409 => new ConflictException($message, $errorCode, $status, $requestId, null, $details),
            $status === 422 => new ValidationException($message, self::fieldErrors($body), $errorCode, $status, $requestId, $details),
            $status === 429 => new RateLimitException($message, self::retryAfter($body) ?? $retryAfterHeader, $errorCode, $status, $requestId, $details),
            $status >= 500 && $status <= 599 => new ServerException($message, $errorCode, $status, $requestId, null, $details),
            default => new SenderTRException($message, $errorCode, $status, $requestId, null, $details),
        };
    }

    /**
     * Parses a Retry-After header given in seconds (HTTP dates are ignored).
     */
    public static function retryAfterHeader(string $value): ?int
    {
        $value = trim($value);

        return preg_match('/^\d{1,9}$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * @param array<mixed> $body
     */
    public static function retryAfter(array $body): ?int
    {
        $value = Data::int($body, 'retry_after');

        return $value !== null && $value >= 0 ? $value : null;
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<string, mixed>
     */
    private static function details(array $body): array
    {
        $details = Data::stringKeys($body);
        unset($details['error'], $details['message'], $details['errors'], $details['retry_after']);

        return $details;
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<string, list<string>>
     */
    private static function fieldErrors(array $body): array
    {
        $errors = $body['errors'] ?? null;
        if (!\is_array($errors)) {
            return [];
        }

        $result = [];
        foreach ($errors as $field => $messages) {
            if (\is_string($messages)) {
                $messages = [$messages];
            }
            if (!\is_array($messages)) {
                continue;
            }
            $list = [];
            foreach ($messages as $item) {
                if (\is_string($item)) {
                    $list[] = $item;
                }
            }
            $result[(string) $field] = $list;
        }

        return $result;
    }
}
