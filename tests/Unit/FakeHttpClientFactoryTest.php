<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\ClientRegistry;
use SenderTR\Exception\TransportException;
use SenderTR\Exception\ValidationException;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\StaticProfileResolver;
use SenderTR\Testing\FakeHttpClientFactory;
use SenderTR\Testing\RecordedRequest;

final class FakeHttpClientFactoryTest extends TestCase
{
    private FakeHttpClientFactory $fake;
    private ClientRegistry $registry;

    protected function setUp(): void
    {
        $this->fake = new FakeHttpClientFactory();
        $this->registry = new ClientRegistry(
            StaticProfileResolver::fromConfig([
                'default' => ['api_key' => 'k-default'],
                'marketing' => ['api_key' => 'k-marketing', 'base_url' => 'https://staging.example.test/api/v1'],
            ]),
            httpClientFactory: $this->fake,
        );
    }

    #[Test]
    public function itRecordsPerProfileHistory(): void
    {
        $this->registry->get()->account()->me();
        $this->registry->get('marketing')->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
        $this->registry->get('marketing')->contacts()->delete(5);

        self::assertCount(3, $this->fake->requests());
        self::assertCount(1, $this->fake->requests('default'));
        self::assertCount(2, $this->fake->requests('marketing'));
        self::assertSame([], $this->fake->requests('unknown'));

        $last = $this->fake->lastRequest('marketing');
        self::assertNotNull($last);
        self::assertSame('DELETE', $last->method);
        self::assertSame('/contacts/5', $last->path, 'Paths are relative to the profile base URL.');
        self::assertTrue($last->is('DELETE', '/contacts/5'));
        self::assertSame('k-marketing', $last->header('X-Api-Key'));
        self::assertNull($last->header('Idempotency-Key'));
        self::assertNull($last->json());

        $send = $this->fake->requests('marketing')[0];
        self::assertSame(['to' => 'a@example.com', 'subject' => 'S'], $send->json());
        self::assertSame('/send', $send->path);

        $this->fake->reset();
        self::assertSame([], $this->fake->requests());
    }

    #[Test]
    public function itServesDefaultResponsesForDocumentedEndpoints(): void
    {
        $client = $this->registry->get();

        $response = $client->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S'));
        self::assertTrue($response->success);
        self::assertStringStartsWith('msg_fake_', (string) $response->id);
        self::assertSame('queued', $response->status);
        self::assertNotNull($response->requestId);

        self::assertSame('msg_abc', $client->messages()->get('msg_abc')->id);
        self::assertSame([], $client->messages()->list()->items());
        self::assertSame([], $client->campaigns()->list()->all());
        self::assertSame('x', $client->lists()->create('x')->name);
        self::assertSame(2, $client->templates()->activate('k1', 2)->activeVersion);
        self::assertSame('Fake account', $client->account()->me()->name);
    }

    #[Test]
    public function undocumentedEndpointsGet404(): void
    {
        $client = $this->fake->create(new Profile('default', 'k'));
        $response = $client->sendRequest(new Request('GET', 'https://api.sendertr.com/v1/unknown'));

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('GET /unknown is not a documented', (string) $response->getBody());
        self::assertTrue($this->fake->requests()[0]->is('GET', '/unknown'));
    }

    #[Test]
    public function itServesQueuedResponsesInOrderAndPerProfile(): void
    {
        $this->fake->queueResponse(200, ['data' => ['account' => ['name' => 'shared-1']]]);
        $this->fake->queueResponse(200, ['data' => ['account' => ['name' => 'marketing']]], profile: 'marketing');
        $this->fake->queueResponse(200, ['data' => ['account' => ['name' => 'shared-2']]]);
        $this->fake->queueError(422, 'validation_failed', 'Geçersiz', ['errors' => ['email' => ['Hatalı']]]);
        $this->fake->queueNetworkError('Connection reset');

        self::assertSame('marketing', $this->registry->get('marketing')->account()->me()->name);
        self::assertSame('shared-1', $this->registry->get()->account()->me()->name);
        self::assertSame('shared-2', $this->registry->get('marketing')->account()->me()->name);

        try {
            $this->registry->get()->verify('x');
            self::fail('ValidationException expected.');
        } catch (ValidationException $e) {
            self::assertSame(['email' => ['Hatalı']], $e->errors);
        }

        try {
            $this->registry->get()->account()->me();
            self::fail('TransportException expected.');
        } catch (TransportException $e) {
            self::assertStringContainsString('Connection reset', $e->getMessage());
        }

        self::assertSame('Fake account', $this->registry->get()->account()->me()->name, 'Back to defaults once the queue is empty.');
    }

    #[Test]
    public function assertSentPassesAndFails(): void
    {
        $this->registry->get()->verify('a@example.com');

        $this->fake->assertSent(static fn(RecordedRequest $r): bool => $r->is('POST', '/verify') && $r->json() === ['email' => 'a@example.com']);

        $this->expectException(AssertionFailedError::class);
        $this->fake->assertSent(static fn(RecordedRequest $r): bool => $r->is('POST', '/send'));
    }

    #[Test]
    public function assertSentWithProfilePassesAndFails(): void
    {
        $this->registry->get('marketing')->account()->me();

        $this->fake->assertSentWithProfile('marketing');

        try {
            $this->fake->assertSentWithProfile('default');
            self::fail('AssertionFailedError expected.');
        } catch (AssertionFailedError $e) {
            self::assertStringContainsString('marketing', $e->getMessage());
        }
    }

    #[Test]
    public function assertNothingSentPassesAndFails(): void
    {
        $this->fake->assertNothingSent();

        $this->registry->get()->account()->me();

        $this->expectException(AssertionFailedError::class);
        $this->fake->assertNothingSent();
    }

    #[Test]
    public function assertSentCountPassesAndFails(): void
    {
        $this->registry->get()->account()->me();
        $this->registry->get('marketing')->account()->me();

        $this->fake->assertSentCount(2);
        $this->fake->assertSentCount(1, 'marketing');

        $this->expectException(AssertionFailedError::class);
        $this->fake->assertSentCount(3);
    }

    /**
     * Every implemented operation works against the fake's default responses,
     * so framework packages can exercise any SDK call without queuing.
     *
     * @return iterable<string, array{\Closure(\SenderTR\Client): mixed, string, string}>
     */
    public static function operations(): iterable
    {
        foreach (\SenderTR\Tests\Resource\OperationsTest::operations() as $name => $operation) {
            yield $name => [$operation[0], $operation[6], $name];
        }
    }

    /**
     * @param \Closure(\SenderTR\Client): mixed $call
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('operations')]
    public function everyOperationHasAWorkingDefaultResponse(\Closure $call, string $type, string $name): void
    {
        if ($name === 'GET /suppressions/{email}') {
            $this->expectException(\SenderTR\Exception\NotFoundException::class);
        }

        $result = $call($this->registry->get());

        if ($type === 'list') {
            self::assertIsArray($result);
        } elseif (class_exists($type)) {
            self::assertInstanceOf($type, $result);
        }
        self::assertCount(1, $this->fake->requests());
    }
}
