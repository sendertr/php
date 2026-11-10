<?php

declare(strict_types=1);

namespace SenderTR\Testing;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use SenderTR\Http\HttpClientFactory;
use SenderTR\Profile;

/**
 * An HttpClientFactory for tests: every client it creates records its requests
 * (per profile) and answers from a queue of responses, or with a default
 * response for documented endpoints. No request ever leaves the process.
 *
 * Framework packages build their user-facing fakes on it.
 *
 *     $fake = new FakeHttpClientFactory();
 *     $registry = new ClientRegistry($resolver, httpClientFactory: $fake);
 *     $fake->queueResponse(202, ['id' => 'msg_1', 'status' => 'queued']);
 *     // ... code under test ...
 *     $fake->assertSent(fn (RecordedRequest $r) => $r->is('POST', '/send'));
 *
 * The assertions use PHPUnit (phpunit/phpunit must be installed).
 */
final class FakeHttpClientFactory implements HttpClientFactory
{
    private const string ANY_PROFILE = "\0any";

    /**
     * Default status codes of the operations documented in spec v1.1.0,
     * keyed by "METHOD path-pattern".
     */
    private const array DEFAULT_STATUS = [
        'POST /send' => 202,
        'POST /send/batch' => 200,
        'GET /messages' => 200,
        'GET /messages/{id}' => 200,
        'DELETE /messages/{id}' => 200,
        'GET /templates' => 200,
        'POST /templates' => 201,
        'GET /templates/{key}' => 200,
        'PUT /templates/{key}' => 200,
        'DELETE /templates/{key}' => 200,
        'POST /templates/{key}/activate/{version}' => 200,
        'POST /verify' => 200,
        'POST /check/content' => 200,
        'GET /me' => 200,
        'GET /webhooks' => 200,
        'POST /webhooks' => 201,
        'GET /contacts' => 200,
        'POST /contacts' => 200,
        'PUT /contacts/{id}' => 200,
        'DELETE /contacts/{id}' => 200,
        'GET /lists' => 200,
        'POST /lists' => 201,
        'GET /segments' => 200,
        'GET /campaigns' => 200,
        'POST /campaigns' => 201,
    ];

    /** @var list<RecordedRequest> */
    private array $history = [];

    /** @var array<string, list<ResponseInterface|string>> queued responses (a string is a network error message) */
    private array $queues = [];

    private int $sequence = 0;

    #[\Override]
    public function create(#[\SensitiveParameter] Profile $profile): ClientInterface
    {
        $name = $profile->name;
        $basePath = rtrim((string) parse_url($profile->baseUrl, \PHP_URL_PATH), '/');

        return new FakeHttpClient(fn(RequestInterface $request): ResponseInterface => $this->handle($name, $basePath, $request));
    }

    /**
     * Queues a response. Responses are served in order; a response queued for
     * a profile is served before the shared queue.
     *
     * @param array<mixed>|string|null $body    arrays are JSON-encoded
     * @param array<string, string>    $headers
     */
    public function queueResponse(int $status = 200, array|string|null $body = null, array $headers = [], ?string $profile = null): self
    {
        if (\is_array($body)) {
            $body = json_encode($body === [] ? new \stdClass() : $body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            $headers += ['Content-Type' => 'application/json'];
        }

        return $this->queue(new Response($status, $headers, $body), $profile);
    }

    /**
     * Queues an API error with the spec's error envelope.
     *
     * @param array<string, mixed> $extra e.g. ['errors' => [...]] or ['retry_after' => 5]
     */
    public function queueError(int $status, string $error, string $message = 'Error', array $extra = [], ?string $profile = null): self
    {
        return $this->queueResponse($status, ['error' => $error, 'message' => $message] + $extra, [], $profile);
    }

    /**
     * Queues a PSR-18 network failure.
     */
    public function queueNetworkError(string $message = 'Connection refused', ?string $profile = null): self
    {
        return $this->queue($message, $profile);
    }

    /**
     * Queues an arbitrary PSR-7 response.
     */
    public function queue(ResponseInterface|string $response, ?string $profile = null): self
    {
        $this->queues[$profile ?? self::ANY_PROFILE][] = $response;

        return $this;
    }

    /**
     * Recorded requests, optionally only those of one profile.
     *
     * @return list<RecordedRequest>
     */
    public function requests(?string $profile = null): array
    {
        if ($profile === null) {
            return $this->history;
        }

        return array_values(array_filter(
            $this->history,
            static fn(RecordedRequest $request): bool => $request->profile === $profile,
        ));
    }

    public function lastRequest(?string $profile = null): ?RecordedRequest
    {
        $requests = $this->requests($profile);

        return $requests === [] ? null : $requests[\count($requests) - 1];
    }

    /**
     * Forgets the history and every queued response.
     */
    public function reset(): void
    {
        $this->history = [];
        $this->queues = [];
    }

    /**
     * Asserts that at least one recorded request satisfies the callback.
     *
     * @param callable(RecordedRequest): bool $callback
     */
    public function assertSent(callable $callback, string $message = ''): void
    {
        $matched = false;
        foreach ($this->history as $request) {
            if ($callback($request) === true) {
                $matched = true;

                break;
            }
        }

        Assert::assertTrue($matched, $message !== '' ? $message : 'No recorded SenderTR request matches the given callback.');
    }

    /**
     * Asserts that at least one request was sent with the given profile.
     */
    public function assertSentWithProfile(string $profile, string $message = ''): void
    {
        Assert::assertNotSame([], $this->requests($profile), $message !== '' ? $message : \sprintf(
            'No SenderTR request was sent with profile "%s". Profiles used: %s.',
            $profile,
            $this->history === [] ? 'none' : implode(', ', array_unique(array_map(
                static fn(RecordedRequest $request): string => $request->profile,
                $this->history,
            ))),
        ));
    }

    /**
     * Asserts that no request was sent at all.
     */
    public function assertNothingSent(string $message = ''): void
    {
        Assert::assertSame([], $this->history, $message !== '' ? $message : \sprintf(
            'Expected no SenderTR request, but %d were sent.',
            \count($this->history),
        ));
    }

    /**
     * Asserts the number of recorded requests (optionally of one profile).
     */
    public function assertSentCount(int $count, ?string $profile = null): void
    {
        Assert::assertCount($count, $this->requests($profile), \sprintf(
            'Expected %d SenderTR request(s)%s, but %d were sent.',
            $count,
            $profile === null ? '' : \sprintf(' with profile "%s"', $profile),
            \count($this->requests($profile)),
        ));
    }

    private function handle(string $profile, string $basePath, RequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, \strlen($basePath));
        }
        $path = $path === '' ? '/' : $path;

        $this->history[] = new RecordedRequest($profile, $request, strtoupper($request->getMethod()), $path);

        $queued = $this->dequeue($profile);
        if (\is_string($queued)) {
            throw new FakeNetworkException($queued, $request);
        }

        $response = $queued ?? $this->defaultResponse($request->getMethod(), $path);
        if (!$response->hasHeader('X-Request-Id')) {
            $response = $response->withHeader('X-Request-Id', \sprintf('req_fake_%d', ++$this->sequence));
        }

        return $response;
    }

    private function dequeue(string $profile): ResponseInterface|string|null
    {
        foreach ([$profile, self::ANY_PROFILE] as $key) {
            if (isset($this->queues[$key]) && $this->queues[$key] !== []) {
                return array_shift($this->queues[$key]);
            }
        }

        return null;
    }

    private function defaultResponse(string $method, string $path): ResponseInterface
    {
        $operation = self::operation(strtoupper($method), $path);
        if ($operation === null) {
            return $this->json(404, ['error' => 'not_found', 'message' => \sprintf('%s %s is not a documented SenderTR API operation.', $method, $path)]);
        }

        $status = self::DEFAULT_STATUS[$operation];

        return match ($operation) {
            'POST /send' => $this->json($status, [
                'success' => true,
                'id' => \sprintf('msg_fake_%d', ++$this->sequence),
                'message_id' => \sprintf('<fake-%d@sendertr.test>', $this->sequence),
                'status' => 'queued',
                'priority' => 'normal',
            ]),
            'GET /messages/{id}' => $this->json($status, [
                'id' => rawurldecode(substr($path, \strlen('/messages/'))),
                'status' => 'queued',
                'events' => [],
            ]),
            'GET /messages', 'GET /templates', 'GET /webhooks', 'GET /contacts',
            'GET /lists', 'GET /segments', 'GET /campaigns' => $this->json($status, [
                'data' => [],
                'meta' => ['current_page' => 1, 'per_page' => 0, 'total' => 0, 'last_page' => 1],
            ]),
            default => $this->json($status, new \stdClass()),
        };
    }

    /**
     * @param array<mixed>|\stdClass $body
     */
    private function json(int $status, array|\stdClass $body): ResponseInterface
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
        );
    }

    private static function operation(string $method, string $path): ?string
    {
        foreach (array_keys(self::DEFAULT_STATUS) as $operation) {
            [$opMethod, $pattern] = explode(' ', $operation, 2);
            if ($opMethod !== $method) {
                continue;
            }
            $regex = '#^' . preg_replace('#\\\{[a-z]+\\\}#', '[^/]+', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, $path) === 1) {
                return $operation;
            }
        }

        return null;
    }
}
