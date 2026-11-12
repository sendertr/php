<?php

declare(strict_types=1);

namespace SenderTR\Internal;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use SenderTR\Client;
use SenderTR\Exception\IdempotencyInProgressException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\TransportException;
use SenderTR\Http\Sleeper;
use SenderTR\Profile;

/**
 * Sends API requests for one profile: authentication, JSON encoding, error
 * mapping, retries and Idempotency-Key handling.
 *
 * Retry rules (spec §9.3):
 *  - retries are disabled unless the profile's retry.max_attempts is above 1;
 *  - 429 is retried for every operation, waiting `retry_after` seconds (body
 *    field, else the Retry-After header);
 *  - 5xx and network errors are retried only for GET requests and for
 *    requests that carry an Idempotency-Key (POST /send, POST /send/batch);
 *  - 409 idempotency_in_progress is retried (same key) with backoff.
 *
 * No function in this class takes the profile, the API key or a PSR-7 request
 * as an argument, so neither can end up in a stack trace.
 *
 * @internal
 */
final class Transport
{
    public const string REQUEST_ID_HEADER = 'X-Request-Id';
    public const string IDEMPOTENCY_HEADER = 'Idempotency-Key';
    public const string API_KEY_HEADER = 'X-Api-Key';
    public const string RETRY_AFTER_HEADER = 'Retry-After';
    public const string REPLAYED_HEADER = 'Idempotent-Replayed';

    /** Base delay of the exponential backoff, in seconds. */
    public const float BACKOFF_BASE = 0.5;
    /** Maximum backoff delay, in seconds. */
    public const float BACKOFF_MAX = 8.0;
    /** A 429 asking to wait longer than this is not retried; the RateLimitException is thrown instead. */
    public const int MAX_RETRY_AFTER = 60;

    public function __construct(
        private readonly Profile $profile,
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly Sleeper $sleeper,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function retriesEnabled(): bool
    {
        return $this->profile->retry->enabled();
    }

    /**
     * Returns the key to send with an idempotent operation: the caller's key,
     * or a generated one when retries are enabled, or null.
     */
    public function idempotencyKeyFor(?string $callerKey): ?string
    {
        if ($callerKey !== null) {
            return Validate::idempotencyKey($callerKey);
        }

        return $this->retriesEnabled() ? self::generateIdempotencyKey() : null;
    }

    public static function generateIdempotencyKey(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param array<string, scalar> $query
     */
    public function get(string $path, array $query = []): ApiResponse
    {
        return $this->send('GET', $path, $query);
    }

    /**
     * @param array<string, scalar> $query
     * @param string|null           $idempotencyKey a final key (already validated), sent as-is;
     *                                              only POST /send and POST /send/batch pass one
     */
    public function send(
        string $method,
        string $path,
        array $query = [],
        mixed $body = null,
        ?string $idempotencyKey = null,
    ): ApiResponse {
        $encodedBody = $body === null ? null : Json::encode($body === [] ? new \stdClass() : $body);
        $retryUnsafe = $method === 'GET' || $idempotencyKey !== null;
        $maxAttempts = $this->profile->retry->maxAttempts;
        $attempt = 0;

        while (true) {
            ++$attempt;
            $canRetry = $attempt < $maxAttempts;

            try {
                $response = $this->httpClient->sendRequest(
                    $this->buildRequest($method, $path, $query, $encodedBody, $idempotencyKey),
                );
            } catch (NetworkExceptionInterface $e) {
                $error = new TransportException(
                    \sprintf('Network error while calling the SenderTR API (%s %s): %s', $method, $path, $e->getMessage()),
                    $e::class,
                );

                if ($canRetry && $retryUnsafe) {
                    $this->wait($this->backoff($attempt), $method, $path, $attempt, null, 'network error');

                    continue;
                }

                throw $error;
            } catch (ClientExceptionInterface $e) {
                throw new TransportException(
                    \sprintf('The HTTP client could not send the SenderTR API request (%s %s): %s', $method, $path, $e->getMessage()),
                    $e::class,
                );
            }

            $status = $response->getStatusCode();
            $requestId = $response->getHeaderLine(self::REQUEST_ID_HEADER);
            $requestId = $requestId === '' ? null : $requestId;
            $rawBody = (string) $response->getBody();

            $this->logger?->debug('SenderTR API response', [
                'profile' => $this->profile->name,
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'request_id' => $requestId,
                'attempt' => $attempt,
            ]);

            if ($status >= 200 && $status < 300) {
                try {
                    $payload = Json::decode($rawBody);
                } catch (\JsonException) {
                    throw new SenderTRException(
                        \sprintf('The SenderTR API returned an invalid JSON response (%s %s, HTTP %d).', $method, $path, $status),
                        null,
                        $status,
                        $requestId,
                    );
                }

                return new ApiResponse($status, $payload, $requestId, $response->getHeaderLine(self::REPLAYED_HEADER) === 'true');
            }

            try {
                $payload = Json::decode($rawBody);
            } catch (\JsonException) {
                $payload = null;
            }

            $exception = ErrorMapper::map(
                $status,
                $payload,
                $requestId,
                ErrorMapper::retryAfterHeader($response->getHeaderLine(self::RETRY_AFTER_HEADER)),
            );

            if ($canRetry && $exception instanceof RateLimitException) {
                $retryAfter = $exception->retryAfter;
                if ($retryAfter === null || $retryAfter <= self::MAX_RETRY_AFTER) {
                    $this->wait($retryAfter ?? $this->backoff($attempt), $method, $path, $attempt, $status, 'rate limited');

                    continue;
                }
            }

            if ($canRetry && $idempotencyKey !== null && $exception instanceof IdempotencyInProgressException) {
                $this->wait($this->backoff($attempt), $method, $path, $attempt, $status, 'idempotent request in progress');

                continue;
            }

            if ($canRetry && $retryUnsafe && $status >= 500 && $status <= 599) {
                $this->wait($this->backoff($attempt), $method, $path, $attempt, $status, 'server error');

                continue;
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, scalar> $query
     */
    private function buildRequest(string $method, string $path, array $query, ?string $body, ?string $idempotencyKey): RequestInterface
    {
        $uri = $this->profile->baseUrl . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
        }

        $request = $this->requestFactory->createRequest($method, $uri)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', \sprintf('sendertr-php/%s PHP/%s', Client::VERSION, \PHP_VERSION))
            ->withHeader(self::API_KEY_HEADER, $this->profile->apiKey);

        if ($idempotencyKey !== null) {
            $request = $request->withHeader(self::IDEMPOTENCY_HEADER, $idempotencyKey);
        }

        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($body));
        }

        return $request;
    }

    private function backoff(int $attempt): float
    {
        return min(self::BACKOFF_MAX, self::BACKOFF_BASE * (2 ** ($attempt - 1)));
    }

    private function wait(float $seconds, string $method, string $path, int $attempt, ?int $status, string $reason): void
    {
        $this->logger?->warning('SenderTR API request will be retried', [
            'profile' => $this->profile->name,
            'method' => $method,
            'path' => $path,
            'status' => $status,
            'reason' => $reason,
            'attempt' => $attempt,
            'delay' => $seconds,
        ]);

        $this->sleeper->sleep($seconds);
    }
}
