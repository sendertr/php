<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SenderTR\Exception\AuthenticationException;
use SenderTR\Exception\ConflictException;
use SenderTR\Exception\ExceptionInterface;
use SenderTR\Exception\IdempotencyKeyReusedException;
use SenderTR\Exception\InsufficientCreditException;
use SenderTR\Exception\NotFoundException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\ServerException;
use SenderTR\Exception\TransportException;
use SenderTR\Exception\ValidationException;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\Tests\Support\RecordingLogger;
use SenderTR\Tests\Support\SdkTestCase;

final class ExceptionMappingTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{int, string, class-string<SenderTRException>}>
     */
    public static function statuses(): iterable
    {
        yield '401' => [401, 'unauthenticated', AuthenticationException::class];
        yield '403' => [403, 'forbidden', AuthenticationException::class];
        yield '402' => [402, 'insufficient_credit', InsufficientCreditException::class];
        yield '404' => [404, 'not_found', NotFoundException::class];
        yield '409' => [409, 'not_cancellable', ConflictException::class];
        yield '409 idempotency_key_reused' => [409, 'idempotency_key_reused', IdempotencyKeyReusedException::class];
        yield '409 idempotency_in_progress' => [409, 'idempotency_in_progress', \SenderTR\Exception\IdempotencyInProgressException::class];
        yield '422' => [422, 'validation_failed', ValidationException::class];
        yield '429' => [429, 'rate_limited', RateLimitException::class];
        yield '500' => [500, 'server_error', ServerException::class];
        yield '502' => [502, 'bad_gateway', ServerException::class];
        yield '503' => [503, 'unavailable', ServerException::class];
        yield '400 (unmapped)' => [400, 'bad_request', SenderTRException::class];
        yield '405 (unmapped)' => [405, 'method_not_allowed', SenderTRException::class];
    }

    /**
     * @param class-string<SenderTRException> $expected
     */
    #[Test]
    #[DataProvider('statuses')]
    public function eachStatusMapsToItsException(int $status, string $errorCode, string $expected): void
    {
        $this->mock->json($status, ['error' => $errorCode, 'message' => 'Açıklama ' . $status], ['X-Request-Id' => 'req_' . $status]);

        try {
            $this->client()->account()->me();
            self::fail('An exception was expected.');
        } catch (SenderTRException $e) {
            self::assertSame($expected, $e::class);
            self::assertInstanceOf(ExceptionInterface::class, $e);
            self::assertSame($errorCode, $e->errorCode);
            self::assertSame($status, $e->httpStatus);
            self::assertSame($status, $e->getCode());
            self::assertSame('req_' . $status, $e->requestId);
            self::assertSame('Açıklama ' . $status, $e->getMessage());
        }
    }

    #[Test]
    public function idempotencyKeyReusedIsAConflict(): void
    {
        $this->mock->json(409, ['error' => 'idempotency_key_reused', 'message' => 'Reused']);

        $this->expectException(ConflictException::class);
        $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'), 'key');
    }

    #[Test]
    public function validationExceptionCarriesFieldErrors(): void
    {
        $this->mock->json(422, [
            'error' => 'validation_failed',
            'message' => 'Geçersiz',
            'errors' => ['to' => ['Geçerli bir adres girin.'], 'subject' => ['Zorunlu.', 'En çok 500 karakter.']],
        ]);

        try {
            $this->client()->messages()->send(new SendRequest(to: 'x', subject: ''));
            self::fail('ValidationException expected.');
        } catch (ValidationException $e) {
            self::assertSame(['to' => ['Geçerli bir adres girin.'], 'subject' => ['Zorunlu.', 'En çok 500 karakter.']], $e->errors);
            self::assertSame(['Zorunlu.', 'En çok 500 karakter.'], $e->errorsFor('subject'));
            self::assertSame([], $e->errorsFor('html'));
        }
    }

    #[Test]
    public function rateLimitExceptionCarriesRetryAfter(): void
    {
        $this->mock->json(429, ['error' => 'rate_limited', 'message' => 'Yavaş', 'retry_after' => 17]);

        try {
            $this->client()->account()->me();
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame(17, $e->retryAfter);
        }
    }

    #[Test]
    public function recipientRateLimitedCarriesLimitAndWindowInDetails(): void
    {
        $this->mock->json(429, ['error' => 'recipient_rate_limited', 'message' => 'Çok sık', 'retry_after' => 240, 'limit' => 30, 'window_minutes' => 10]);

        try {
            $this->client()->account()->me();
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame('recipient_rate_limited', $e->errorCode);
            self::assertSame(240, $e->retryAfter);
            self::assertSame(30, $e->details['limit']);
            self::assertSame(10, $e->details['window_minutes']);
        }
    }

    #[Test]
    public function domainInUseIsAConflictWithItsCounts(): void
    {
        $this->mock->json(409, ['error' => 'domain_in_use', 'message' => 'Kullanımda', 'active_campaigns' => 2, 'smtp_credentials' => 1]);

        try {
            $this->client()->domains()->delete(12);
            self::fail('ConflictException expected.');
        } catch (ConflictException $e) {
            self::assertSame('domain_in_use', $e->errorCode);
            self::assertSame(2, $e->details['active_campaigns']);
            self::assertSame(1, $e->details['smtp_credentials']);
        }
    }

    #[Test]
    public function domainErrorsMapByStatus(): void
    {
        $this->mock->json(403, ['error' => 'domain_scope_restricted', 'message' => 'Kapsam']);
        $this->mock->json(404, ['error' => 'domain_not_found', 'message' => 'Yok']);
        $this->mock->json(409, ['error' => 'domain_exists', 'message' => 'Var']);
        $this->mock->json(422, ['error' => 'domain_limit_reached', 'message' => 'Limit']);

        $client = $this->client();
        $expected = [AuthenticationException::class, NotFoundException::class, ConflictException::class, ValidationException::class];
        $calls = [
            static fn() => $client->domains()->create('magaza-ornek.com'),
            static fn() => $client->domains()->get(1),
            static fn() => $client->domains()->create('magaza-ornek.com'),
            static fn() => $client->domains()->create('magaza-ornek.com'),
        ];
        foreach ($calls as $i => $call) {
            try {
                $call();
                self::fail($expected[$i] . ' expected.');
            } catch (SenderTRException $e) {
                self::assertInstanceOf($expected[$i], $e);
            }
        }
    }

    #[Test]
    public function nonJsonErrorBodiesStillMapByStatus(): void
    {
        $this->mock->raw(502, '<html>Bad gateway</html>', ['X-Request-Id' => 'req_html']);

        try {
            $this->client()->account()->me();
            self::fail('ServerException expected.');
        } catch (ServerException $e) {
            self::assertNull($e->errorCode);
            self::assertSame(502, $e->httpStatus);
            self::assertSame('req_html', $e->requestId);
            self::assertSame('The SenderTR API returned HTTP 502.', $e->getMessage());
        }
    }

    #[Test]
    public function incompleteErrorEnvelopesFallBackToAGenericMessage(): void
    {
        $this->mock->json(400, ['error' => 'bad_request']);

        try {
            $this->client()->account()->me();
            self::fail('SenderTRException expected.');
        } catch (SenderTRException $e) {
            self::assertSame(SenderTRException::class, $e::class);
            self::assertSame('bad_request', $e->errorCode);
            self::assertSame('The SenderTR API returned HTTP 400 (bad_request).', $e->getMessage());
        }
    }

    #[Test]
    public function invalidJsonOnSuccessIsReported(): void
    {
        $this->mock->raw(200, '{not json', ['X-Request-Id' => 'req_bad']);

        try {
            $this->client()->account()->me();
            self::fail('SenderTRException expected.');
        } catch (SenderTRException $e) {
            self::assertSame(200, $e->httpStatus);
            self::assertSame('req_bad', $e->requestId);
            self::assertStringContainsString('invalid JSON', $e->getMessage());
        }
    }

    #[Test]
    public function networkErrorsBecomeTransportExceptions(): void
    {
        $this->mock->append(new ConnectException('cURL error 7: Failed to connect', new Request('GET', self::BASE . '/me', ['X-Api-Key' => self::API_KEY])));

        try {
            $this->client()->account()->me();
            self::fail('TransportException expected.');
        } catch (TransportException $e) {
            self::assertNull($e->httpStatus);
            self::assertNull($e->errorCode);
            self::assertNull($e->requestId);
            self::assertSame(ConnectException::class, $e->clientExceptionClass);
            self::assertNull($e->getPrevious(), 'The PSR-18 exception references the request and must not be chained.');
            self::assertStringContainsString('cURL error 7', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{\Closure(SdkTestCase): void}>
     */
    public static function failures(): iterable
    {
        yield 'API error' => [static function (SdkTestCase $t): void {
            /** @var self $t */
            $t->mock->json(422, ['error' => 'validation_failed', 'message' => 'Geçersiz', 'errors' => ['to' => ['x']]]);
        }];
        yield 'server error' => [static function (SdkTestCase $t): void {
            /** @var self $t */
            $t->mock->json(500, ['error' => 'server_error', 'message' => 'Hata']);
        }];
        yield 'network error' => [static function (SdkTestCase $t): void {
            /** @var self $t */
            $t->mock->append(new ConnectException('Connection refused', new Request('POST', self::BASE . '/send', ['X-Api-Key' => self::API_KEY])));
        }];
    }

    /**
     * The API key never appears in an exception's message, var_export/print_r
     * output or trace arguments, nor in anything logged.
     *
     * @param \Closure(SdkTestCase): void $arrange
     */
    #[Test]
    #[DataProvider('failures')]
    public function theApiKeyNeverLeaks(\Closure $arrange): void
    {
        $arrange($this);
        $logger = new RecordingLogger();
        $client = $this->client($this->profile(maxAttempts: 2), $logger);
        $arrange($this);

        try {
            $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
            self::fail('An exception was expected.');
        } catch (SenderTRException $e) {
            self::assertStringNotContainsString(self::API_KEY, $e->getMessage());
            self::assertStringNotContainsString(self::API_KEY, var_export($e, true));
            self::assertStringNotContainsString(self::API_KEY, print_r($e, true));
            self::assertStringNotContainsString(self::API_KEY, (string) $e);
            self::assertStringNotContainsString(self::API_KEY, $e->getTraceAsString());
            foreach ($e->getTrace() as $frame) {
                self::assertArrayNotHasKey('args', $frame, 'Exceptions carry no trace arguments.');
            }
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('X-Api-Key', var_export($e, true), 'Exceptions never carry request headers.');
        }

        self::assertNotSame([], $logger->records);
        self::assertStringNotContainsString(self::API_KEY, $logger->dump());
        self::assertStringNotContainsString('X-Api-Key', $logger->dump());
    }

    #[Test]
    public function profileValidationErrorsDoNotLeakTheKey(): void
    {
        try {
            Profile::fromArray('default', ['api_key' => self::API_KEY, 'timeout' => 'slow']);
            self::fail('InvalidArgumentException expected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString(self::API_KEY, var_export($e, true));
            self::assertStringNotContainsString(self::API_KEY, print_r($e, true));
            self::assertStringNotContainsString(self::API_KEY, (string) $e);
        }
    }

    #[Test]
    public function codeSpecificErrorFieldsAreKeptAsDetails(): void
    {
        $this->mock->json(403, ['error' => 'domain_not_allowed', 'message' => 'Alan adı yetkisiz', 'allowed_domains' => ['example.com']]);
        $this->mock->json(402, ['error' => 'insufficient_credit', 'message' => 'Kredi yok', 'required' => 100, 'balance' => 20]);
        $this->mock->json(429, ['error' => 'daily_limit_exceeded', 'message' => 'Limit', 'limit' => 1000, 'used' => 1000], ['Retry-After' => '30']);

        $client = $this->client();
        foreach ([
            [static fn() => $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S')), ['allowed_domains' => ['example.com']]],
            [static fn() => $client->verifyBulk(['a@example.com']), ['required' => 100, 'balance' => 20]],
            [static fn() => $client->account()->me(), ['limit' => 1000, 'used' => 1000]],
        ] as [$call, $details]) {
            try {
                $call();
                self::fail('An exception was expected.');
            } catch (SenderTRException $e) {
                self::assertSame($details, $e->details);
                if ($e instanceof RateLimitException) {
                    self::assertSame(30, $e->retryAfter, 'The Retry-After header is used when the body has no retry_after.');
                }
            }
        }
    }
}
