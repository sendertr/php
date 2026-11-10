<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use SenderTR\Exception\AuthenticationException;
use SenderTR\Exception\ConflictException;
use SenderTR\Exception\IdempotencyKeyReusedException;
use SenderTR\Exception\InsufficientCreditException;
use SenderTR\Exception\NotFoundException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\ServerException;
use SenderTR\Exception\ValidationException;

/**
 * Maps an HTTP error status and the error envelope
 * `{error, message, errors?, retry_after?}` to an exception.
 *
 * @internal
 */
final class ErrorMapper
{
    public static function map(int $status, mixed $payload, ?string $requestId): SenderTRException
    {
        $body = \is_array($payload) ? $payload : [];
        $errorCode = Data::string($body, 'error');
        $apiMessage = Data::string($body, 'message');
        $message = $apiMessage !== null && $apiMessage !== ''
            ? $apiMessage
            : \sprintf('The SenderTR API returned HTTP %d%s.', $status, $errorCode !== null ? ' (' . $errorCode . ')' : '');

        return match (true) {
            $status === 401, $status === 403 => new AuthenticationException($message, $errorCode, $status, $requestId),
            $status === 402 => new InsufficientCreditException($message, $errorCode, $status, $requestId),
            $status === 404 => new NotFoundException($message, $errorCode, $status, $requestId),
            $status === 409 && $errorCode === IdempotencyKeyReusedException::ERROR_CODE
                => new IdempotencyKeyReusedException($message, $errorCode, $status, $requestId),
            $status === 409 => new ConflictException($message, $errorCode, $status, $requestId),
            $status === 422 => new ValidationException($message, self::fieldErrors($body), $errorCode, $status, $requestId),
            $status === 429 => new RateLimitException($message, self::retryAfter($body), $errorCode, $status, $requestId),
            $status >= 500 && $status <= 599 => new ServerException($message, $errorCode, $status, $requestId),
            default => new SenderTRException($message, $errorCode, $status, $requestId),
        };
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
