<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SenderTR\Client;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\ServerException;
use SenderTR\Exception\TransportException;
use SenderTR\Message\SendRequest;
use SenderTR\Tests\Support\Fixtures;
use SenderTR\Tests\Support\SdkTestCase;

final class RetryTest extends SdkTestCase
{
    private function connectError(): ConnectException
    {
        return new ConnectException('Connection refused', new Request('GET', self::BASE . '/me'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function failureKinds(): iterable
    {
        yield '429' => ['429'];
        yield '500' => ['500'];
        yield '503' => ['503'];
        yield 'network' => ['network'];
        yield '422' => ['422'];
    }

    private function queueFailure(string $kind): void
    {
        match ($kind) {
            '429' => $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 1]),
            '500' => $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']),
            '503' => $this->mock->json(503, ['error' => 'unavailable', 'message' => 'x']),
            'network' => $this->mock->append($this->connectError()),
            '422' => $this->mock->json(422, ['error' => 'validation_failed', 'message' => 'x']),
            default => throw new \LogicException($kind),
        };
    }

    #[Test]
    #[DataProvider('failureKinds')]
    public function retriesAreDisabledByDefault(string $kind): void
    {
        $this->queueFailure($kind);
        $this->queueFailure($kind);

        try {
            $this->client()->account()->me();
            self::fail('An exception was expected.');
        } catch (SenderTRException) {
        }

        self::assertSame(1, $this->mock->count());
        self::assertSame([], $this->sleeper->sleeps());
    }

    #[Test]
    public function rateLimitsAreRetriedAfterRetryAfterSeconds(): void
    {
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 7]);
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 2]);
        $this->mock->json(200, ['data' => ['account' => ['id' => 1]]]);

        $result = $this->client($this->profile(maxAttempts: 3))->account()->me();

        self::assertSame(1, $result->id);
        self::assertSame(3, $this->mock->count());
        self::assertSame([7.0, 2.0], $this->sleeper->sleeps());
    }

    /**
     * 429 means the request was not processed: it is retried for every
     * operation, including non-idempotent ones.
     */
    #[Test]
    public function rateLimitsAreRetriedForNonIdempotentOperationsToo(): void
    {
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 1]);
        $this->mock->json(200, ['result' => 'valid']);

        $this->client($this->profile(maxAttempts: 2))->verify('a@example.com');

        self::assertSame(2, $this->mock->count());
        self::assertFalse($this->mock->last()->hasHeader('Idempotency-Key'));
    }

    #[Test]
    public function rateLimitsWithoutRetryAfterUseBackoff(): void
    {
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x']);
        $this->mock->json(200, ['data' => []]);

        $this->client($this->profile(maxAttempts: 2))->account()->me();

        self::assertSame([0.5], $this->sleeper->sleeps());
    }

    #[Test]
    public function longRetryAfterIsNotWaitedFor(): void
    {
        $this->mock->json(429, ['error' => 'daily_limit', 'message' => 'x', 'retry_after' => 3600]);
        $this->mock->json(200, ['data' => []]);

        try {
            $this->client($this->profile(maxAttempts: 3))->account()->me();
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame(3600, $e->retryAfter);
        }

        self::assertSame(1, $this->mock->count());
        self::assertSame([], $this->sleeper->sleeps());
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed}>
     */
    public static function retryableOperations(): iterable
    {
        yield 'GET /me' => [static fn(Client $c): mixed => $c->account()->me()];
        yield 'GET /messages' => [static fn(Client $c): mixed => $c->messages()->list()];
        yield 'GET /suppressions/{email}' => [static fn(Client $c): mixed => $c->suppressions()->get('a@example.com')];
        yield 'GET /segments/{id}' => [static fn(Client $c): mixed => $c->segments()->get(9)];
        yield 'POST /send' => [static fn(Client $c): mixed => $c->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'))];
        yield 'POST /send/batch' => [static fn(Client $c): mixed => $c->messages()->sendBatch([new SendRequest(to: 'a@example.com', subject: 'S')])];
    }

    /**
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('retryableOperations')]
    public function serverAndNetworkErrorsAreRetriedForGetAndIdempotentSends(\Closure $call): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->append($this->connectError());
        $this->mock->json(502, ['error' => 'bad_gateway', 'message' => 'x']);
        $this->mock->json(202, ['id' => 'msg_1', 'data' => []]);

        $call($this->client($this->profile(maxAttempts: 4)));

        self::assertSame(4, $this->mock->count());
        self::assertSame([0.5, 1.0, 2.0], $this->sleeper->sleeps());

        $keys = array_map(static fn($r): string => $r->getHeaderLine('Idempotency-Key'), $this->mock->requests());
        if ($this->mock->last()->getMethod() === 'GET') {
            self::assertSame(['', '', '', ''], $keys, 'GET requests carry no Idempotency-Key.');
        } else {
            self::assertNotSame('', $keys[0], 'A key is generated for /send and /send/batch.');
            self::assertSame([$keys[0], $keys[0], $keys[0], $keys[0]], $keys, 'The generated key is reused on every attempt.');
        }
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed}>
     */
    public static function nonIdempotentOperations(): iterable
    {
        yield 'POST /verify' => [static fn(Client $c): mixed => $c->verify('a@example.com')];
        yield 'POST /verify/bulk' => [static fn(Client $c): mixed => $c->verifyBulk(['a@example.com'])];
        yield 'POST /check/content' => [static fn(Client $c): mixed => $c->checkContent(['subject' => 'S', 'html' => 'x'])];
        yield 'POST /recipients/forget' => [static fn(Client $c): mixed => $c->recipients()->forget('a@example.com')];
        yield 'POST /templates' => [static fn(Client $c): mixed => $c->templates()->create(['key' => 'k1'])];
        yield 'PUT /templates/{key}' => [static fn(Client $c): mixed => $c->templates()->newVersion('k1', ['html' => 'x'])];
        yield 'DELETE /templates/{key}' => [static fn(Client $c): mixed => $c->templates()->delete('k1')];
        yield 'POST /templates/{key}/activate/{version}' => [static fn(Client $c): mixed => $c->templates()->activate('k1', 1)];
        yield 'DELETE /messages/{id}' => [static fn(Client $c): mixed => $c->messages()->cancel('msg_1')];
        yield 'POST /suppressions/removal-requests' => [static fn(Client $c): mixed => $c->suppressions()->requestRemoval('a@example.com', 'Adres sahibi doğruladı')];
        yield 'POST /suppressions' => [static fn(Client $c): mixed => $c->suppressions()->create('a@example.com')];
        yield 'DELETE /suppressions/{email}' => [static fn(Client $c): mixed => $c->suppressions()->delete('a@example.com')];
        yield 'POST /webhooks' => [static fn(Client $c): mixed => $c->webhooks()->create('https://x', ['delivered'])];
        yield 'DELETE /webhooks/{id}' => [static fn(Client $c): mixed => $c->webhooks()->delete(1)];
        yield 'POST /webhooks/ecommerce' => [static fn(Client $c): mixed => $c->ecommerce()->track(['event' => 'order.created', 'email' => 'a@example.com'])];
        yield 'POST /contacts' => [static fn(Client $c): mixed => $c->contacts()->upsert(['email' => 'a@example.com'])];
        yield 'POST /contacts/bulk' => [static fn(Client $c): mixed => $c->contacts()->bulkUpsert([['email' => 'a@example.com']])];
        yield 'PUT /contacts/{id}' => [static fn(Client $c): mixed => $c->contacts()->update(1, ['city' => 'x'])];
        yield 'DELETE /contacts/{id}' => [static fn(Client $c): mixed => $c->contacts()->delete(1)];
        yield 'POST /lists' => [static fn(Client $c): mixed => $c->lists()->create('x')];
        yield 'PUT /lists/{id}' => [static fn(Client $c): mixed => $c->lists()->update(1, ['name' => 'x'])];
        yield 'DELETE /lists/{id}' => [static fn(Client $c): mixed => $c->lists()->delete(1)];
        yield 'POST /campaigns' => [static fn(Client $c): mixed => $c->campaigns()->createDraft(['name' => 'x'])];
    }

    /**
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('nonIdempotentOperations')]
    public function serverErrorsAreNotRetriedForOtherWrites(\Closure $call): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->json(200, ['data' => []]);

        try {
            $call($this->client($this->profile(maxAttempts: 5)));
            self::fail('ServerException expected.');
        } catch (ServerException) {
        }

        self::assertSame(1, $this->mock->count());
        self::assertFalse($this->mock->last()->hasHeader('Idempotency-Key'), 'Only /send and /send/batch carry an Idempotency-Key.');
    }

    /**
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('nonIdempotentOperations')]
    public function networkErrorsAreNotRetriedForOtherWrites(\Closure $call): void
    {
        $this->mock->append($this->connectError());
        $this->mock->json(200, ['data' => []]);

        try {
            $call($this->client($this->profile(maxAttempts: 5)));
            self::fail('TransportException expected.');
        } catch (TransportException) {
        }

        self::assertSame(1, $this->mock->count());
    }

    #[Test]
    public function maxAttemptsIsRespected(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->mock->json(503, ['error' => 'unavailable', 'message' => 'x']);
        }

        try {
            $this->client($this->profile(maxAttempts: 3))->account()->me();
            self::fail('ServerException expected.');
        } catch (ServerException $e) {
            self::assertSame(503, $e->httpStatus);
        }

        self::assertSame(3, $this->mock->count());
        self::assertSame([0.5, 1.0], $this->sleeper->sleeps());
    }

    #[Test]
    public function backoffIsCapped(): void
    {
        for ($i = 0; $i < 7; ++$i) {
            $this->mock->append($this->connectError());
        }
        $this->mock->json(200, ['data' => []]);

        $this->client($this->profile(maxAttempts: 8))->account()->me();

        self::assertSame([0.5, 1.0, 2.0, 4.0, 8.0, 8.0, 8.0], $this->sleeper->sleeps());
    }

    #[Test]
    public function aGeneratedIdempotencyKeyIsReusedAcrossRetriesOfOneCall(): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->append($this->connectError());
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 0]);
        $this->mock->json(202, ['id' => 'msg_1']);
        $this->mock->json(202, ['id' => 'msg_2']);

        $client = $this->client($this->profile(maxAttempts: 4));
        $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
        $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));

        $keys = array_map(static fn($r): string => $r->getHeaderLine('Idempotency-Key'), $this->mock->requests());
        self::assertCount(5, $keys);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $keys[0]);
        self::assertSame([$keys[0], $keys[0], $keys[0], $keys[0]], \array_slice($keys, 0, 4), 'Same key on every attempt of a logical call.');
        self::assertNotSame($keys[0], $keys[4], 'A new logical call gets a new key.');

        $bodies = array_map(static fn($r): string => (string) $r->getBody(), $this->mock->requests());
        self::assertCount(1, array_unique(\array_slice($bodies, 0, 4)), 'The body is identical on every attempt.');
    }

    #[Test]
    public function aCallerKeyIsSentUnchangedOnEveryAttempt(): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->json(200, ['data' => []]);

        $this->client($this->profile(maxAttempts: 2))->messages()->sendBatch([new SendRequest(to: 'a@example.com', subject: 'S')], idempotencyKey: 'order-1001');

        self::assertSame(2, $this->mock->count());
        foreach ($this->mock->requests() as $request) {
            self::assertSame('order-1001', $request->getHeaderLine('Idempotency-Key'));
        }
    }

    #[Test]
    public function aCallerKeyMakesSendRetryableOnServerErrors(): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->json(202, ['id' => 'msg_1']);

        $this->client($this->profile(maxAttempts: 2))->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'k-1');

        self::assertSame(2, $this->mock->count());
    }

    #[Test]
    public function withoutRetriesNoKeyIsGeneratedButACallerKeyIsSent(): void
    {
        $this->mock->json(202, ['id' => 'msg_1']);
        $this->mock->json(202, ['id' => 'msg_2']);

        $client = $this->client();
        $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
        $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'caller-key');

        self::assertFalse($this->mock->requests()[0]->hasHeader('Idempotency-Key'));
        self::assertSame('caller-key', $this->mock->requests()[1]->getHeaderLine('Idempotency-Key'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('k', 129)];
        yield 'newline' => ["a\nb"];
        yield 'non-ascii' => ['anahtar-ş'];
        yield 'leading space' => [' key'];
    }

    #[Test]
    #[DataProvider('invalidKeys')]
    public function invalidIdempotencyKeysAreRejectedBeforeSending(string $key): void
    {
        try {
            $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), $key);
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function aKeyOf128CharactersIsAccepted(): void
    {
        $this->mock->json(202, ['id' => 'msg_1']);
        $key = str_repeat('k', 128);

        $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), $key);

        self::assertSame($key, $this->mock->last()->getHeaderLine('Idempotency-Key'));
    }

    #[Test]
    public function theRetryAfterHeaderIsUsedWhenTheBodyHasNoRetryAfter(): void
    {
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x'], ['Retry-After' => '4']);
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'x', 'retry_after' => 3], ['Retry-After' => '9']);
        $this->mock->json(200, ['data' => ['account' => ['id' => 1]]]);

        $this->client($this->profile(maxAttempts: 3))->account()->me();

        self::assertSame([4.0, 3.0], $this->sleeper->sleeps(), 'The body field wins over the header.');
    }

    #[Test]
    public function idempotencyInProgressIsRetriedWithTheSameKey(): void
    {
        $this->mock->json(409, ['error' => 'idempotency_in_progress', 'message' => 'x']);
        $this->mock->json(202, ['success' => true, 'id' => 'msg_1'], ['Idempotent-Replayed' => 'true']);

        $response = $this->client($this->profile(maxAttempts: 3))->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'order-7');

        self::assertSame('msg_1', $response->id);
        self::assertTrue($response->replayed);
        self::assertSame([0.5], $this->sleeper->sleeps());
        self::assertSame(['order-7', 'order-7'], array_map(static fn($r): string => $r->getHeaderLine('Idempotency-Key'), $this->mock->requests()));
    }

    #[Test]
    public function idempotencyInProgressIsThrownWithoutRetries(): void
    {
        $this->mock->json(409, ['error' => 'idempotency_in_progress', 'message' => 'x']);

        $this->expectException(\SenderTR\Exception\IdempotencyInProgressException::class);

        $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'order-7');
    }

    #[Test]
    public function queueUnavailableIsRetriedWithTheSameKey(): void
    {
        $this->mock->json(503, ['error' => 'queue_unavailable', 'message' => 'Kuyruğa alınamadı']);
        $this->mock->json(202, Fixtures::sendAccepted());

        $this->client($this->profile(maxAttempts: 2))->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'siparis-1001');

        self::assertSame(2, $this->mock->count());
        self::assertSame('siparis-1001', $this->mock->last()->getHeaderLine('Idempotency-Key'));
    }

    #[Test]
    public function queueUnavailableIsAServerException(): void
    {
        $this->mock->json(503, ['error' => 'queue_unavailable', 'message' => 'Kuyruğa alınamadı']);

        try {
            $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
            self::fail('ServerException expected.');
        } catch (\SenderTR\Exception\ServerException $e) {
            self::assertSame('queue_unavailable', $e->errorCode);
            self::assertSame(503, $e->httpStatus);
        }
    }
}
