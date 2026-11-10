<?php

declare(strict_types=1);

namespace SenderTR\Tests\Support;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use SenderTR\Client;
use SenderTR\ClientRegistry;
use SenderTR\Profile;
use SenderTR\RetryConfig;
use SenderTR\StaticProfileResolver;
use SenderTR\Testing\FakeSleeper;

abstract class SdkTestCase extends TestCase
{
    public const string API_KEY = 'str_test_7f3a9c1e5b2d4f6a8c0e1b3d5f7a9c1e';
    public const string BASE = 'https://api.sendertr.com/v1';

    protected GuzzleMock $mock;
    protected FakeSleeper $sleeper;

    protected function setUp(): void
    {
        $this->mock = new GuzzleMock();
        $this->sleeper = new FakeSleeper();
    }

    protected function profile(int $maxAttempts = 1, bool $split = false, string $name = 'default', string $apiKey = self::API_KEY): Profile
    {
        return new Profile(
            name: $name,
            apiKey: $apiKey,
            retry: new RetryConfig($maxAttempts),
            splitRecipients: $split,
        );
    }

    protected function client(?Profile $profile = null, ?RecordingLogger $logger = null): Client
    {
        $profile ??= $this->profile();
        $registry = new ClientRegistry(
            new StaticProfileResolver([$profile]),
            $profile->name,
            $this->mock->factory(),
            logger: $logger,
            sleeper: $this->sleeper,
        );

        return $registry->get();
    }

    /**
     * @return array<mixed>|null
     */
    protected static function jsonBody(RequestInterface $request): ?array
    {
        $body = (string) $request->getBody();
        if ($body === '') {
            return null;
        }
        $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * Asserts method, full URL, X-Api-Key, Idempotency-Key and JSON body of a request.
     *
     * @param array<mixed>|null $body
     */
    protected static function assertRequest(
        RequestInterface $request,
        string $method,
        string $pathAndQuery,
        ?array $body = null,
        string|bool|null $idempotencyKey = false,
        string $apiKey = self::API_KEY,
    ): void {
        self::assertSame($method, $request->getMethod());
        self::assertSame(self::BASE . $pathAndQuery, (string) $request->getUri());
        self::assertSame($apiKey, $request->getHeaderLine('X-Api-Key'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));

        if ($idempotencyKey === false || $idempotencyKey === null) {
            self::assertFalse($request->hasHeader('Idempotency-Key'), 'No Idempotency-Key header expected.');
        } elseif ($idempotencyKey === true) {
            self::assertNotSame('', $request->getHeaderLine('Idempotency-Key'));
        } else {
            self::assertSame($idempotencyKey, $request->getHeaderLine('Idempotency-Key'));
        }

        if ($body === null) {
            self::assertSame('', (string) $request->getBody());
            self::assertFalse($request->hasHeader('Content-Type'));
        } else {
            self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
            self::assertSame($body, self::jsonBody($request));
        }
    }

    /**
     * @param array<string, string> $headers
     */
    protected static function jsonResponse(int $status, mixed $body, array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
