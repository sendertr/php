<?php

declare(strict_types=1);

namespace SenderTR\Tests\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SenderTR\Client;
use SenderTR\Enum\ConsentStatus;
use SenderTR\Enum\MessageEventType;
use SenderTR\Enum\MessageStatus;
use SenderTR\Enum\Priority;
use SenderTR\Message\Message;
use SenderTR\Message\SendRequest;
use SenderTR\Message\SendResponse;
use SenderTR\Model\Contact;
use SenderTR\Model\Template;
use SenderTR\Response\Page;
use SenderTR\Response\Result;
use SenderTR\Tests\Support\SdkTestCase;

/**
 * Every operation of spec v1.1.0, through Guzzle MockHandler and the default
 * GuzzleHttpClientFactory: method, URL, X-Api-Key, Idempotency-Key, JSON body.
 */
final class OperationsTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{\Closure(Client): mixed, int, string, string, array<mixed>|null}>
     */
    public static function operations(): iterable
    {
        $send = new SendRequest(to: 'ayse@example.com', subject: 'Merhaba', html: '<p>Merhaba</p>');

        yield 'POST /send' => [
            static fn(Client $c): mixed => $c->messages()->send($send),
            202, 'POST', '/send',
            ['to' => 'ayse@example.com', 'subject' => 'Merhaba', 'html' => '<p>Merhaba</p>'],
        ];
        yield 'POST /send/batch' => [
            static fn(Client $c): mixed => $c->messages()->sendBatch([$send], new SendRequest(fromEmail: 'noreply@example.com')),
            200, 'POST', '/send/batch',
            [
                'defaults' => ['from_email' => 'noreply@example.com'],
                'messages' => [['to' => 'ayse@example.com', 'subject' => 'Merhaba', 'html' => '<p>Merhaba</p>']],
            ],
        ];
        yield 'GET /messages' => [
            static fn(Client $c): mixed => $c->messages()->list(MessageStatus::Delivered, new \DateTimeImmutable('2026-11-01'), '2026-11-09', 50),
            200, 'GET', '/messages?status=delivered&from=2026-11-01&to_date=2026-11-09&per_page=50', null,
        ];
        yield 'GET /messages/{id}' => [
            static fn(Client $c): mixed => $c->messages()->get('msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD'),
            200, 'GET', '/messages/msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD', null,
        ];
        yield 'DELETE /messages/{id}' => [
            static fn(Client $c): mixed => $c->messages()->cancel('<abc@mail.example.com>'),
            200, 'DELETE', '/messages/%3Cabc%40mail.example.com%3E', null,
        ];
        yield 'GET /templates' => [
            static fn(Client $c): mixed => $c->templates()->list(),
            200, 'GET', '/templates', null,
        ];
        yield 'POST /templates' => [
            static fn(Client $c): mixed => $c->templates()->create(new Template(key: 'order-created', name: 'Sipariş', subject: 'Siparişiniz {{no}}', html: '<p>{{no}}</p>')),
            201, 'POST', '/templates',
            ['key' => 'order-created', 'name' => 'Sipariş', 'subject' => 'Siparişiniz {{no}}', 'html' => '<p>{{no}}</p>'],
        ];
        yield 'GET /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->get('order-created'),
            200, 'GET', '/templates/order-created', null,
        ];
        yield 'PUT /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->newVersion('order created', ['subject' => 'Yeni', 'html' => '<p>v2</p>']),
            200, 'PUT', '/templates/order%20created', ['subject' => 'Yeni', 'html' => '<p>v2</p>'],
        ];
        yield 'DELETE /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->delete('order-created'),
            200, 'DELETE', '/templates/order-created', null,
        ];
        yield 'POST /templates/{key}/activate/{version}' => [
            static fn(Client $c): mixed => $c->templates()->activate('order-created', 3),
            200, 'POST', '/templates/order-created/activate/3', null,
        ];
        yield 'POST /verify' => [
            static fn(Client $c): mixed => $c->verify('ayse@example.com'),
            200, 'POST', '/verify', ['email' => 'ayse@example.com'],
        ];
        yield 'POST /check/content' => [
            static fn(Client $c): mixed => $c->checkContent(['subject' => 'Kampanya', 'html' => '<p>İndirim</p>']),
            200, 'POST', '/check/content', ['subject' => 'Kampanya', 'html' => '<p>İndirim</p>'],
        ];
        yield 'GET /me' => [
            static fn(Client $c): mixed => $c->account()->me(),
            200, 'GET', '/me', null,
        ];
        yield 'GET /webhooks' => [
            static fn(Client $c): mixed => $c->webhooks()->list(),
            200, 'GET', '/webhooks', null,
        ];
        yield 'POST /webhooks' => [
            static fn(Client $c): mixed => $c->webhooks()->create(['url' => 'https://example.com/hook']),
            201, 'POST', '/webhooks', ['url' => 'https://example.com/hook'],
        ];
        yield 'GET /contacts' => [
            static fn(Client $c): mixed => $c->contacts()->list(),
            200, 'GET', '/contacts', null,
        ];
        yield 'POST /contacts' => [
            static fn(Client $c): mixed => $c->contacts()->upsert(new Contact(
                email: 'ayse@example.com',
                firstName: 'Ayşe',
                customFields: ['plan' => 'pro'],
                listIds: [3, 5],
                consentStatus: ConsentStatus::Granted,
            )),
            200, 'POST', '/contacts',
            ['email' => 'ayse@example.com', 'first_name' => 'Ayşe', 'custom_fields' => ['plan' => 'pro'], 'list_ids' => [3, 5], 'consent_status' => 'onay'],
        ];
        yield 'PUT /contacts/{id}' => [
            static fn(Client $c): mixed => $c->contacts()->update(42, new Contact(city: 'İzmir')),
            200, 'PUT', '/contacts/42', ['city' => 'İzmir'],
        ];
        yield 'DELETE /contacts/{id}' => [
            static fn(Client $c): mixed => $c->contacts()->delete(42),
            200, 'DELETE', '/contacts/42', null,
        ];
        yield 'GET /lists' => [
            static fn(Client $c): mixed => $c->lists()->list(),
            200, 'GET', '/lists', null,
        ];
        yield 'POST /lists' => [
            static fn(Client $c): mixed => $c->lists()->create(['name' => 'Bülten']),
            201, 'POST', '/lists', ['name' => 'Bülten'],
        ];
        yield 'GET /segments' => [
            static fn(Client $c): mixed => $c->segments()->list(),
            200, 'GET', '/segments', null,
        ];
        yield 'GET /campaigns' => [
            static fn(Client $c): mixed => $c->campaigns()->list(),
            200, 'GET', '/campaigns', null,
        ];
        yield 'POST /campaigns' => [
            static fn(Client $c): mixed => $c->campaigns()->createDraft(['name' => 'Kasım', 'list_id' => 3]),
            201, 'POST', '/campaigns', ['name' => 'Kasım', 'list_id' => 3],
        ];
    }

    /**
     * @param \Closure(Client): mixed $call
     * @param array<mixed>|null       $body
     */
    #[Test]
    #[DataProvider('operations')]
    public function itSendsTheDocumentedRequest(\Closure $call, int $status, string $method, string $pathAndQuery, ?array $body): void
    {
        $this->mock->json($status, ['ok' => true]);

        $result = $call($this->client());

        self::assertSame(1, $this->mock->count());
        // Retries are disabled and no key was given: no Idempotency-Key anywhere.
        self::assertRequest($this->mock->last(), $method, $pathAndQuery, $body, idempotencyKey: false);
        self::assertStringStartsWith('sendertr-php/', $this->mock->last()->getHeaderLine('User-Agent'));
        self::assertTrue($result instanceof Result || $result instanceof Page || $result instanceof SendResponse || $result instanceof Message);
    }

    /**
     * @return iterable<string, array{0: \Closure(Client): mixed}>
     */
    public static function untypedOperations(): iterable
    {
        $typedOrPaged = [
            'POST /send', 'GET /messages', 'GET /messages/{id}',
            'GET /templates', 'GET /webhooks', 'GET /contacts', 'GET /lists', 'GET /segments', 'GET /campaigns',
        ];
        foreach (self::operations() as $name => $operation) {
            if (!\in_array($name, $typedOrPaged, true)) {
                yield $name => [$operation[0], $operation[1]];
            }
        }
    }

    /**
     * Operations without a documented response schema return the decoded payload as a Result.
     *
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('untypedOperations')]
    public function untypedOperationsReturnAResult(\Closure $call, int $status): void
    {
        $this->mock->json($status, ['anything' => ['nested' => 1]], ['X-Request-Id' => 'req_42']);

        $result = $call($this->client());

        self::assertInstanceOf(Result::class, $result);
        self::assertSame(['anything' => ['nested' => 1]], $result->payload);
        self::assertSame(['nested' => 1], $result->get('anything'));
        self::assertTrue($result->has('anything'));
        self::assertNull($result->get('missing'));
        self::assertSame($status, $result->statusCode);
        self::assertSame('req_42', $result->requestId);
    }

    #[Test]
    public function sendReturnsATypedResponse(): void
    {
        $this->mock->json(202, [
            'success' => true,
            'id' => 'msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD',
            'message_id' => '<x@sendertr.com>',
            'status' => 'queued',
            'priority' => 'critical',
            'expires_at' => '2026-11-10T12:00:00+03:00',
        ], ['X-Request-Id' => 'req_send']);

        $response = $this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S', priority: Priority::Critical));

        self::assertTrue($response->success);
        self::assertSame('msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD', $response->id);
        self::assertSame('<x@sendertr.com>', $response->messageId);
        self::assertSame('queued', $response->status);
        self::assertSame('critical', $response->priority);
        self::assertSame('2026-11-10T12:00:00+03:00', $response->expiresAt?->format(\DATE_ATOM));
        self::assertSame('req_send', $response->requestId);
        self::assertSame(['to' => 'a@example.com', 'subject' => 'S', 'priority' => 'critical'], self::jsonBody($this->mock->last()));
    }

    #[Test]
    public function getReturnsATypedMessageWithEvents(): void
    {
        $this->mock->json(200, [
            'id' => 'msg_1',
            'message_id' => '<m@x>',
            'to' => 'a@example.com',
            'subject' => 'S',
            'status' => 'delivered',
            'priority' => 'normal',
            'smtp_code' => '250',
            'smtp_response' => '250 OK',
            'tags' => ['welcome'],
            'metadata' => ['order' => 7],
            'sent_at' => '2026-11-09 10:00:00',
            'created_at' => '2026-11-09 09:59:58',
            'events' => [
                ['event' => 'queued', 'at' => '2026-11-09T09:59:58Z'],
                ['event' => 'delivered', 'at' => '2026-11-09T10:00:01Z', 'detail' => 'ok', 'dsn_code' => '2.0.0', 'server' => 'mx.example.com'],
                ['event' => 'teleported'],
            ],
        ]);

        $message = $this->client()->messages()->get('msg_1');

        self::assertSame('msg_1', $message->id);
        self::assertSame(MessageStatus::Delivered, $message->status);
        self::assertSame('delivered', $message->rawStatus);
        self::assertSame('250', $message->smtpCode);
        self::assertSame(['welcome'], $message->tags);
        self::assertSame(['order' => 7], $message->metadata);
        self::assertSame('2026-11-09 10:00:00', $message->sentAt);
        self::assertCount(3, $message->events);
        self::assertSame(MessageEventType::Queued, $message->events[0]->event);
        self::assertSame(MessageEventType::Delivered, $message->events[1]->event);
        self::assertSame('2.0.0', $message->events[1]->dsnCode);
        self::assertSame('mx.example.com', $message->events[1]->server);
        self::assertSame('2026-11-09T10:00:01+00:00', $message->events[1]->at?->format(\DATE_ATOM));
        self::assertNull($message->events[2]->event, 'Unknown event values are kept raw, not guessed.');
        self::assertSame('teleported', $message->events[2]->rawEvent);
    }

    #[Test]
    public function listReturnsAPageOfMessages(): void
    {
        $this->mock->json(200, [
            'data' => [['id' => 'msg_1', 'status' => 'sent'], ['id' => 'msg_2', 'status' => 'bounced']],
            'meta' => ['current_page' => 1, 'per_page' => 2, 'total' => 2, 'last_page' => 1],
        ]);

        $page = $this->client()->messages()->list();

        self::assertRequest($this->mock->last(), 'GET', '/messages');
        self::assertCount(2, $page);
        self::assertSame(MessageStatus::Bounced, $page->items()[1]->status);
        self::assertSame(2, $page->meta()?->total);
        self::assertFalse($page->hasNextPage());
    }

    #[Test]
    public function genericListsBuildPagesFromDataOrTopLevelLists(): void
    {
        $this->mock->json(200, ['data' => [['key' => 'a']], 'meta' => ['current_page' => 1, 'last_page' => 1]]);
        $this->mock->json(200, [['key' => 'b'], ['key' => 'c']]);
        $this->mock->json(200, ['templates' => [['key' => 'd']]]);

        $client = $this->client();
        $withMeta = $client->templates()->list();
        $topLevel = $client->templates()->list();
        $unknownShape = $client->templates()->list();

        self::assertSame([['key' => 'a']], $withMeta->items());
        self::assertSame(1, $withMeta->meta()?->lastPage);
        self::assertSame([['key' => 'b'], ['key' => 'c']], $topLevel->items());
        self::assertNull($topLevel->meta());
        self::assertSame([], $unknownShape->items(), 'No field names are guessed.');
        self::assertSame(['templates' => [['key' => 'd']]], $unknownShape->result()->payload);
    }
}
