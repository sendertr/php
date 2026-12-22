<?php

declare(strict_types=1);

namespace SenderTR\Testing;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use SenderTR\Http\HttpClientFactory;
use SenderTR\Internal\Data;
use SenderTR\Profile;

/**
 * An HttpClientFactory for tests: every client it creates records its requests
 * (per profile) and answers from a queue of responses, or with a default
 * response for documented endpoints. Default responses follow the spec's
 * response schemas and echo the request where that is natural (POST /send,
 * POST /send/batch accept every message; created records echo their fields).
 * GET /suppressions/{email} answers 404 not_suppressed. No request ever
 * leaves the process.
 *
 * Framework packages build their user-facing fakes on it.
 *
 *     $fake = new FakeHttpClientFactory();
 *     $registry = new ClientRegistry($resolver, httpClientFactory: $fake);
 *     $fake->queueError(422, 'validation_failed', 'Geçersiz', ['errors' => ['to' => ['Geçersiz adres']]]);
 *     // ... code under test ...
 *     $fake->assertSent(fn (RecordedRequest $r) => $r->is('POST', '/send'));
 *
 * The assertions use PHPUnit (phpunit/phpunit must be installed).
 */
final class FakeHttpClientFactory implements HttpClientFactory
{
    private const string ANY_PROFILE = "\0any";

    /**
     * Default status codes of the operations of spec v1.5.0 that this SDK
     * implements, keyed by "METHOD path-pattern". Aliases (/email/send,
     * /email/batch, /email/verify, /account) and POST /webhooks/ecommerce/{token}
     * are not implemented and answer 404 here.
     */
    public const array DEFAULT_STATUS = [
        'POST /send' => 202,
        'POST /send/batch' => 200,
        'GET /messages' => 200,
        'GET /messages/{id}' => 200,
        'DELETE /messages/{id}' => 200,
        'GET /stats' => 200,
        'POST /recipients/forget' => 200,
        'GET /templates' => 200,
        'POST /templates' => 201,
        'GET /templates/{key}' => 200,
        'PUT /templates/{key}' => 200,
        'DELETE /templates/{key}' => 200,
        'POST /templates/{key}/activate/{version}' => 200,
        'POST /check/content' => 200,
        'POST /verify' => 200,
        'POST /verify/bulk' => 200,
        'GET /me' => 200,
        'GET /suppressions' => 200,
        'POST /suppressions' => 201,
        'GET /suppressions/removal-requests' => 200,
        'POST /suppressions/removal-requests' => 201,
        'GET /suppressions/removal-requests/{id}' => 200,
        'GET /suppressions/{email}' => 404,
        'DELETE /suppressions/{email}' => 200,
        'GET /webhooks' => 200,
        'POST /webhooks' => 201,
        'GET /webhooks/sample' => 200,
        'GET /webhooks/{id}' => 200,
        'PATCH /webhooks/{id}' => 200,
        'DELETE /webhooks/{id}' => 204,
        'POST /webhooks/ecommerce' => 200,
        'GET /domains' => 200,
        'POST /domains' => 201,
        'GET /domains/{id}' => 200,
        'POST /domains/{id}/verify' => 200,
        'DELETE /domains/{id}' => 204,
        'GET /contacts' => 200,
        'POST /contacts' => 201,
        'POST /contacts/bulk' => 200,
        'GET /contacts/{id}' => 200,
        'PUT /contacts/{id}' => 200,
        'DELETE /contacts/{id}' => 200,
        'GET /lists' => 200,
        'POST /lists' => 201,
        'GET /lists/{id}' => 200,
        'PUT /lists/{id}' => 200,
        'DELETE /lists/{id}' => 200,
        'GET /segments' => 200,
        'GET /segments/{id}' => 200,
        'GET /campaigns' => 200,
        'POST /campaigns' => 201,
        'GET /campaigns/{id}' => 200,
        'PUT /campaigns/{id}' => 200,
        'DELETE /campaigns/{id}' => 200,
    ];

    private const string NOW = '2026-11-11T10:00:00+03:00';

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

        $response = $queued ?? $this->defaultResponse($request->getMethod(), $path, $request);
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

    private function defaultResponse(string $method, string $path, RequestInterface $request): ResponseInterface
    {
        $operation = self::operation(strtoupper($method), $path);
        if ($operation === null) {
            return $this->json(404, ['error' => 'not_found', 'message' => \sprintf('%s %s is not a documented SenderTR API operation.', $method, $path)]);
        }

        $status = self::DEFAULT_STATUS[$operation];
        $body = self::requestBody($request);
        $segment = static fn(int $index): string => rawurldecode(explode('/', trim($path, '/'))[$index] ?? '');
        $emptyPage = ['data' => [], 'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 0, 'last_page' => 1, 'from' => null, 'to' => null]];

        return match ($operation) {
            'POST /send' => $this->json($status, $this->accepted($body)),
            'POST /send/batch' => $this->json($status, $this->batch($body)),
            'GET /messages', 'GET /suppressions', 'GET /suppressions/removal-requests', 'GET /contacts',
            'GET /lists', 'GET /segments', 'GET /campaigns' => $this->json($status, $emptyPage),
            'GET /templates' => $this->json($status, ['data' => [], 'meta' => ['total' => 0, 'limit' => 200]]),
            'GET /webhooks', 'GET /domains' => $this->json($status, ['data' => []]),
            'POST /domains' => $this->json($status, ['data' => self::domain(++$this->sequence, self::string($body, 'domain'))]),
            'GET /domains/{id}', 'POST /domains/{id}/verify' => $this->json($status, ['data' => self::domain((int) $segment(1), 'example.com')]),
            'GET /messages/{id}' => $this->json($status, [
                'id' => $segment(1), 'message_id' => $segment(1), 'to' => 'recipient@example.com', 'status' => 'queued',
                'priority' => 'normal', 'tags' => [], 'metadata' => null, 'created_at' => self::NOW, 'events' => [],
            ]),
            'DELETE /messages/{id}' => $this->json($status, ['success' => true, 'id' => $segment(1), 'message_id' => $segment(1), 'status' => 'cancelled']),
            'POST /recipients/forget' => $this->json($status, [
                'success' => true, 'email' => self::string($body, 'email'), 'deleted' => [], 'skipped_in_progress' => 0,
                'anonymized' => 0, 'review_pending' => 0, 'not_processed_for_restricted_key' => [],
                'suppressed' => false, 'retained' => ['suppression_list', 'traffic_logs_5651', 'sending_decisions', 'contacts'], 'message' => 'OK',
            ]),
            'GET /stats' => $this->json($status, ['data' => self::stats(self::queryValue($request, 'days'))]),
            'POST /templates', 'PUT /templates/{key}' => $this->json($status, ['data' => [
                'key' => $operation === 'POST /templates' ? self::string($body, 'key') : $segment(1),
                'active_version' => 1, 'variables' => [], 'versions' => [], 'created_at' => self::NOW, 'updated_at' => self::NOW,
            ] + array_intersect_key($body, array_flip(['name', 'subject', 'html', 'text', 'from_email', 'from_name', 'reply_to']))]),
            'GET /templates/{key}' => $this->json($status, ['data' => ['key' => $segment(1), 'active_version' => 1, 'variables' => [], 'versions' => []]]),
            'POST /templates/{key}/activate/{version}' => $this->json($status, ['data' => [
                'key' => $segment(1), 'active_version' => (int) $segment(3), 'variables' => [], 'versions' => [],
            ]]),
            'DELETE /templates/{key}' => $this->json($status, ['success' => true, 'deleted' => $segment(1)]),
            'POST /check/content' => $this->json($status, [
                'score' => 100, 'checks' => [], 'warnings' => [], 'suggestions' => [], 'security' => ['score' => 0, 'reasons' => []],
                'sender_domain' => ['domain' => null, 'registered_at' => null, 'is_young' => false],
                'would_block' => ['new_account' => false, 'established_account' => false, 'this_account' => false], 'filtre' => null, 'note' => '',
            ]),
            'POST /verify' => $this->json($status, self::verification(self::string($body, 'email'))),
            'POST /verify/bulk' => $this->json($status, ['results' => array_map(
                static fn(mixed $email): array => self::verification(\is_string($email) ? $email : ''),
                \is_array($body['emails'] ?? null) ? $body['emails'] : [],
            )]),
            'GET /me' => $this->json($status, ['data' => [
                'account' => ['id' => 1, 'name' => 'Fake account', 'status' => 'active'],
                'credits' => ['balance' => 0, 'expires_at' => null, 'lots' => []], 'sending_domains' => [], 'abilities' => null,
                'plan' => ['code' => 'free', 'name' => 'Free'],
                'limits' => ['transactional_daily' => null, 'transactional_monthly' => null],
                'usage' => ['transactional_today' => 0, 'transactional_this_month' => 0],
            ]]),
            'GET /suppressions/{email}' => $this->json($status, ['error' => 'not_suppressed', 'message' => 'The address is not suppressed.']),
            'POST /suppressions' => $this->json($status, ['data' => [
                'email' => self::string($body, 'email'), 'reason' => 'manual', 'reason_label' => 'Elle eklendi', 'blocks_transactional' => true,
                'source' => 'api', 'source_label' => 'API', 'source_stream' => null, 'source_campaign_id' => null,
                'note' => $body['note'] ?? null, 'created_at' => self::NOW, 'expires_at' => null,
            ]]),
            'DELETE /suppressions/{email}' => $this->json($status, ['data' => ['email' => $segment(1), 'removed' => true, 'remaining_suppression' => null]]),
            'POST /suppressions/removal-requests' => $this->json($status, ['data' => [
                'id' => ++$this->sequence, 'email' => self::string($body, 'email'), 'status' => 'pending', 'suppression_reason' => null,
                'note' => $body['note'] ?? null, 'decision_note' => null, 'created_at' => self::NOW, 'decided_at' => null,
            ]]),
            'GET /suppressions/removal-requests/{id}' => $this->json($status, ['data' => ['id' => (int) $segment(2), 'status' => 'pending']]),
            'POST /webhooks' => $this->json($status, ['data' => self::webhook(
                ++$this->sequence,
                self::string($body, 'url'),
                $body['events'] ?? [],
            ) + ['secret' => str_repeat('0', 64)]]),
            'GET /webhooks/{id}' => $this->json($status, ['data' => self::webhook((int) $segment(1), 'https://example.com/webhooks/sendertr', ['delivered'])]),
            'PATCH /webhooks/{id}' => $this->json($status, ['data' => self::webhook(
                (int) $segment(1),
                \is_string($body['url'] ?? null) ? $body['url'] : 'https://example.com/webhooks/sendertr',
                $body['events'] ?? ['delivered'],
                \is_bool($body['is_active'] ?? null) ? $body['is_active'] : true,
            )]),
            'GET /webhooks/sample' => $this->json($status, [self::sampleEvent(self::queryValue($request, 'event') ?? 'delivered')]),
            'DELETE /webhooks/{id}', 'DELETE /domains/{id}' => new Response($status),
            'POST /webhooks/ecommerce' => $this->json($status, ['ok' => true, 'event' => self::string($body, 'event')]),
            'POST /contacts', 'PUT /contacts/{id}' => $this->json($status, ['data' => [
                'id' => $operation === 'POST /contacts' ? ++$this->sequence : (int) $segment(1), 'consent_status' => 'bilinmiyor', 'lists' => [],
            ] + array_intersect_key($body, array_flip(['email', 'first_name', 'last_name', 'phone', 'city', 'status']))]),
            'POST /contacts/bulk' => $this->json($status, [
                'created' => \is_array($body['contacts'] ?? null) ? \count($body['contacts']) : 0, 'updated' => 0, 'failed' => 0, 'errors' => [],
            ]),
            'GET /contacts/{id}' => $this->json($status, ['data' => ['id' => (int) $segment(1), 'consent_status' => 'bilinmiyor', 'lists' => []]]),
            'DELETE /contacts/{id}', 'DELETE /lists/{id}', 'DELETE /campaigns/{id}' => $this->json($status, ['data' => ['deleted' => true, 'id' => (int) $segment(1)]]),
            'POST /lists', 'PUT /lists/{id}' => $this->json($status, ['data' => [
                'id' => $operation === 'POST /lists' ? ++$this->sequence : (int) $segment(1), 'is_tacir_list' => false, 'member_count' => 0,
            ] + array_intersect_key($body, array_flip(['name', 'description', 'is_tacir_list']))]),
            'GET /lists/{id}' => $this->json($status, ['data' => ['id' => (int) $segment(1), 'is_tacir_list' => false, 'member_count' => 0]]),
            'GET /segments/{id}' => $this->json($status, ['data' => ['id' => (int) $segment(1), 'estimated_count' => 0]]),
            'POST /campaigns' => $this->json($status, ['data' => [
                'id' => ++$this->sequence, 'status' => 'draft', 'message_type' => $body['message_type'] ?? 'marketing',
            ] + array_intersect_key($body, array_flip(['name', 'subject', 'from_email', 'from_name', 'preview_text', 'template_id']))]),
            'GET /campaigns/{id}' => $this->json($status, ['data' => ['id' => (int) $segment(1), 'status' => 'draft']]),
            'PUT /campaigns/{id}' => $this->json($status, ['data' => [
                'id' => (int) $segment(1), 'status' => 'draft',
            ] + array_intersect_key($body, array_flip(['name', 'subject', 'from_email', 'from_name', 'preview_text', 'template_id', 'message_type']))]),
            default => $this->json($status, new \stdClass()),
        };
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function accepted(array $message): array
    {
        $id = \sprintf('msg_fake_%d', ++$this->sequence);

        return [
            'success' => true,
            'id' => $id,
            'message_id' => \sprintf('fake-%d@sendertr.test', $this->sequence),
            'status' => 'queued',
            'priority' => \is_string($message['priority'] ?? null) ? $message['priority'] : 'normal',
            'expires_at' => self::NOW,
            'recipients' => [[
                'email' => self::string($message, 'to'),
                'role' => 'to',
                'id' => $id,
                'message_id' => \sprintf('fake-%d@sendertr.test', $this->sequence),
                'status' => 'queued',
            ]],
        ];
    }

    /**
     * Accepts every message of the batch.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function batch(array $body): array
    {
        $messages = \is_array($body['messages'] ?? null) ? array_values($body['messages']) : [];
        $results = [];
        foreach ($messages as $index => $message) {
            $accepted = $this->accepted(\is_array($message) ? Data::stringKeys($message) : []);
            unset($accepted['recipients']);
            $results[] = ['index' => $index] + $accepted;
        }

        return ['accepted' => \count($results), 'rejected' => 0, 'results' => $results];
    }

    /**
     * @return array<string, mixed>
     */
    private static function webhook(int $id, string $url, mixed $events, bool $active = true): array
    {
        return [
            'id' => $id, 'url' => $url, 'events' => $events, 'is_active' => $active, 'created_at' => self::NOW,
            'fail_count' => 0, 'last_triggered_at' => null, 'created_via' => 'api',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function sampleEvent(string $event): array
    {
        return [
            'event' => $event, 'id' => 'evt_fake', 'timestamp' => self::NOW,
            'data' => $event === 'domain.verified'
                ? ['domain_id' => 1, 'domain' => 'example.com', 'verified_at' => self::NOW, 'timestamp' => self::NOW]
                : ['source' => 'transactional', 'email' => 'recipient@example.com'],
        ];
    }

    /**
     * An empty period.
     *
     * @return array<string, mixed>
     */
    private static function stats(?string $days): array
    {
        $days = $days === null ? 30 : (int) $days;
        $now = new \DateTimeImmutable(self::NOW);

        return [
            'days' => $days,
            'from' => $now->modify(\sprintf('-%d days', max(0, $days - 1)))->format('Y-m-d'),
            'to' => $now->format('Y-m-d'),
            'transactional' => [
                'sent' => 0, 'delivered' => 0, 'bounced' => 0, 'complained' => 0, 'deferred' => 0, 'failed' => 0, 'opened' => 0, 'clicked' => 0,
                'rates' => ['delivery' => null, 'bounce' => null, 'complaint' => null, 'open' => null, 'click' => null, 'ctor' => null],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function domain(int $id, string $domain): array
    {
        return [
            'id' => $id, 'domain' => $domain, 'verified' => false, 'verified_at' => null, 'last_checked_at' => null, 'created_at' => self::NOW,
            'checks' => ['dkim' => 'pending', 'dmarc' => 'pending', 'spf' => 'pending', 'return_path' => null],
            'return_path_required' => false,
            'young' => ['is_young' => false, 'until' => null, 'daily_cap' => null],
            'records' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function verification(string $email): array
    {
        return [
            'email' => $email, 'result' => 'valid', 'score' => 100, 'mx_found' => true, 'smtp_check' => true, 'smtp_message' => '250 OK',
            'is_disposable' => false, 'is_role_based' => false, 'is_catch_all' => false, 'is_spam_trap' => false,
            'kod' => 'kabul', 'charged' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function requestBody(RequestInterface $request): array
    {
        $stream = $request->getBody();
        $body = (string) $stream;
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $decoded = $body === '' ? null : json_decode($body, true);

        return \is_array($decoded) ? Data::stringKeys($decoded) : [];
    }

    private static function queryValue(RequestInterface $request, string $name): ?string
    {
        parse_str($request->getUri()->getQuery(), $query);
        $value = $query[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? $value : '';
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
