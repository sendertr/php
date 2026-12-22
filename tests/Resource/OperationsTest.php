<?php

declare(strict_types=1);

namespace SenderTR\Tests\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SenderTR\Client;
use SenderTR\Enum\CampaignStatus;
use SenderTR\Enum\ConsentSource;
use SenderTR\Enum\ConsentStatus;
use SenderTR\Enum\ContactStatus;
use SenderTR\Enum\EcommerceEventType;
use SenderTR\Enum\MessageStatus;
use SenderTR\Enum\MessageType;
use SenderTR\Enum\RemovalRequestStatus;
use SenderTR\Enum\SuppressionReason;
use SenderTR\Enum\WebhookEventType;
use SenderTR\Message\BatchResponse;
use SenderTR\Message\Message;
use SenderTR\Message\MessageCancellation;
use SenderTR\Message\RecipientForgetResult;
use SenderTR\Message\SendRequest;
use SenderTR\Message\SendResponse;
use SenderTR\Model\Account;
use SenderTR\Model\Campaign;
use SenderTR\Model\CampaignRequest;
use SenderTR\Model\Contact;
use SenderTR\Model\ContactBulkResult;
use SenderTR\Model\ContactRequest;
use SenderTR\Model\ContentCheckRequest;
use SenderTR\Model\ContentCheckResult;
use SenderTR\Model\Deletion;
use SenderTR\Model\DomainWithRecords;
use SenderTR\Model\EcommerceEvent;
use SenderTR\Model\EcommerceResult;
use SenderTR\Model\MailingList;
use SenderTR\Model\RemovalRequest;
use SenderTR\Model\Segment;
use SenderTR\Model\Stats;
use SenderTR\Model\Suppression;
use SenderTR\Model\SuppressionRemoval;
use SenderTR\Model\Template;
use SenderTR\Model\TemplateRequest;
use SenderTR\Model\VerificationResult;
use SenderTR\Model\WebhookSubscription;
use SenderTR\Response\Page;
use SenderTR\Tests\Support\Fixtures;
use SenderTR\Tests\Support\SdkTestCase;
use SenderTR\Webhook\WebhookEvent;

/**
 * Every operation of spec v1.5.0 implemented by the SDK, through Guzzle
 * MockHandler and the default GuzzleHttpClientFactory: method, URL,
 * X-Api-Key, Idempotency-Key, JSON body and the type of the result.
 */
final class OperationsTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{\Closure(Client): mixed, int, string, string, array<mixed>|null, mixed, string}>
     */
    public static function operations(): iterable
    {
        $send = new SendRequest(to: 'ayse@example.com', subject: 'Merhaba', html: '<p>Merhaba</p>');
        $data = static fn(array $payload): array => ['data' => $payload];

        yield 'POST /send' => [
            static fn(Client $c): mixed => $c->messages()->send($send),
            202, 'POST', '/send',
            ['to' => 'ayse@example.com', 'subject' => 'Merhaba', 'html' => '<p>Merhaba</p>'],
            Fixtures::sendAccepted(), SendResponse::class,
        ];
        yield 'POST /send/batch' => [
            static fn(Client $c): mixed => $c->messages()->sendBatch([$send], new SendRequest(fromEmail: 'bildirim@example.com')),
            200, 'POST', '/send/batch',
            [
                'defaults' => ['from_email' => 'bildirim@example.com'],
                'messages' => [['to' => 'ayse@example.com', 'subject' => 'Merhaba', 'html' => '<p>Merhaba</p>']],
            ],
            Fixtures::batchResponse(), BatchResponse::class,
        ];
        yield 'GET /messages' => [
            static fn(Client $c): mixed => $c->messages()->list(MessageStatus::Rejected, new \DateTimeImmutable('2026-11-01'), '2026-11-09', 50, 2),
            200, 'GET', '/messages?status=rejected&from=2026-11-01&to_date=2026-11-09&per_page=50&page=2', null,
            Fixtures::page(Fixtures::message(), 2, 2), Page::class,
        ];
        yield 'GET /stats' => [
            static fn(Client $c): mixed => $c->messages()->stats(7),
            200, 'GET', '/stats?days=7', null,
            $data(Fixtures::stats()), Stats::class,
        ];
        yield 'GET /messages/{id}' => [
            static fn(Client $c): mixed => $c->messages()->get('msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD'),
            200, 'GET', '/messages/msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD', null,
            Fixtures::message(), Message::class,
        ];
        yield 'DELETE /messages/{id}' => [
            static fn(Client $c): mixed => $c->messages()->cancel('abc@mail.example.com'),
            200, 'DELETE', '/messages/abc%40mail.example.com', null,
            ['success' => true, 'id' => null, 'message_id' => 'abc@mail.example.com', 'status' => 'cancelled'], MessageCancellation::class,
        ];
        yield 'POST /recipients/forget' => [
            static fn(Client $c): mixed => $c->recipients()->forget('ayse@example.com'),
            200, 'POST', '/recipients/forget', ['email' => 'ayse@example.com'],
            ['success' => true, 'email' => 'ayse@example.com', 'deleted' => ['delivery_logs' => 3], 'skipped_in_progress' => 0, 'suppressed' => false, 'retained' => [], 'message' => 'OK'],
            RecipientForgetResult::class,
        ];
        yield 'GET /templates' => [
            static fn(Client $c): mixed => $c->templates()->list(),
            200, 'GET', '/templates', null,
            ['data' => [['key' => 'a1', 'name' => 'A', 'active_version' => 1, 'updated_at' => null]], 'meta' => ['total' => 1, 'limit' => 200]], Page::class,
        ];
        yield 'POST /templates' => [
            static fn(Client $c): mixed => $c->templates()->create(new TemplateRequest(key: 'siparis-alindi', name: 'Sipariş', subject: 'Siparişiniz {{no}}', html: '<p>{{no}}</p>', fromName: 'Kırtasiye Dünyası')),
            201, 'POST', '/templates',
            ['key' => 'siparis-alindi', 'name' => 'Sipariş', 'subject' => 'Siparişiniz {{no}}', 'html' => '<p>{{no}}</p>', 'from_name' => 'Kırtasiye Dünyası'],
            $data(Fixtures::template()), Template::class,
        ];
        yield 'GET /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->get('siparis-alindi'),
            200, 'GET', '/templates/siparis-alindi', null,
            $data(Fixtures::template()), Template::class,
        ];
        yield 'PUT /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->newVersion('siparis.alindi_v2', ['subject' => 'Yeni', 'html' => '<p>v2</p>']),
            200, 'PUT', '/templates/siparis.alindi_v2', ['subject' => 'Yeni', 'html' => '<p>v2</p>'],
            $data(Fixtures::template()), Template::class,
        ];
        yield 'DELETE /templates/{key}' => [
            static fn(Client $c): mixed => $c->templates()->delete('siparis-alindi'),
            200, 'DELETE', '/templates/siparis-alindi', null,
            ['success' => true, 'deleted' => 'siparis-alindi'], Deletion::class,
        ];
        yield 'POST /templates/{key}/activate/{version}' => [
            static fn(Client $c): mixed => $c->templates()->activate('siparis-alindi', 3),
            200, 'POST', '/templates/siparis-alindi/activate/3', null,
            $data(Fixtures::template()), Template::class,
        ];
        yield 'POST /check/content' => [
            static fn(Client $c): mixed => $c->checkContent(new ContentCheckRequest(subject: 'Kampanya', html: '<p>İndirim</p>', fromEmail: 'bulten@example.com')),
            200, 'POST', '/check/content', ['subject' => 'Kampanya', 'html' => '<p>İndirim</p>', 'from_email' => 'bulten@example.com'],
            Fixtures::contentCheck(), ContentCheckResult::class,
        ];
        yield 'POST /verify' => [
            static fn(Client $c): mixed => $c->verify('ayse@example.com'),
            200, 'POST', '/verify', ['email' => 'ayse@example.com'],
            Fixtures::verification(), VerificationResult::class,
        ];
        yield 'POST /verify/bulk' => [
            static fn(Client $c): mixed => $c->verifyBulk(['ayse@example.com', 'info@example.com']),
            200, 'POST', '/verify/bulk', ['emails' => ['ayse@example.com', 'info@example.com']],
            ['results' => [Fixtures::verification(), Fixtures::verification('info@example.com')]], 'list',
        ];
        yield 'GET /me' => [
            static fn(Client $c): mixed => $c->account()->me(),
            200, 'GET', '/me', null,
            $data(Fixtures::account()), Account::class,
        ];
        yield 'GET /suppressions' => [
            static fn(Client $c): mixed => $c->suppressions()->list('ayse@example.com', SuppressionReason::Invalid, '2026-10-01', 500),
            200, 'GET', '/suppressions?email=ayse%40example.com&reason=invalid&since=2026-10-01&per_page=500', null,
            Fixtures::page(Fixtures::suppression()), Page::class,
        ];
        yield 'POST /suppressions' => [
            static fn(Client $c): mixed => $c->suppressions()->create('ayse@example.com', 'Hesap kapandı'),
            201, 'POST', '/suppressions', ['email' => 'ayse@example.com', 'note' => 'Hesap kapandı'],
            $data(Fixtures::suppression()), Suppression::class,
        ];
        yield 'DELETE /suppressions/{email}' => [
            static fn(Client $c): mixed => $c->suppressions()->delete('ayse+test@example.com'),
            200, 'DELETE', '/suppressions/ayse%2Btest%40example.com', null,
            ['data' => ['email' => 'ayse+test@example.com', 'removed' => true]], SuppressionRemoval::class,
        ];
        yield 'GET /suppressions/{email}' => [
            static fn(Client $c): mixed => $c->suppressions()->get('ayse+test@example.com'),
            200, 'GET', '/suppressions/ayse%2Btest%40example.com', null,
            $data(Fixtures::suppression()), Suppression::class,
        ];
        yield 'GET /suppressions/removal-requests' => [
            static fn(Client $c): mixed => $c->suppressions()->removalRequests(RemovalRequestStatus::Pending, 200),
            200, 'GET', '/suppressions/removal-requests?status=pending&per_page=200', null,
            Fixtures::page(Fixtures::removalRequest()), Page::class,
        ];
        yield 'POST /suppressions/removal-requests' => [
            static fn(Client $c): mixed => $c->suppressions()->requestRemoval('ayse@example.com', 'Adres düzeltildi'),
            201, 'POST', '/suppressions/removal-requests', ['email' => 'ayse@example.com', 'note' => 'Adres düzeltildi'],
            $data(Fixtures::removalRequest()), RemovalRequest::class,
        ];
        yield 'GET /suppressions/removal-requests/{id}' => [
            static fn(Client $c): mixed => $c->suppressions()->removalRequest(31),
            200, 'GET', '/suppressions/removal-requests/31', null,
            $data(Fixtures::removalRequest()), RemovalRequest::class,
        ];
        yield 'GET /webhooks' => [
            static fn(Client $c): mixed => $c->webhooks()->list(),
            200, 'GET', '/webhooks', null,
            ['data' => [Fixtures::webhook()]], Page::class,
        ];
        yield 'POST /webhooks' => [
            static fn(Client $c): mixed => $c->webhooks()->create('https://example.com/hook', [WebhookEventType::Delivered, 'bounced']),
            201, 'POST', '/webhooks', ['url' => 'https://example.com/hook', 'events' => ['delivered', 'bounced']],
            $data(Fixtures::webhook(true)), WebhookSubscription::class,
        ];
        yield 'GET /webhooks/sample' => [
            static fn(Client $c): mixed => $c->webhooks()->sample(WebhookEventType::Bounced),
            200, 'GET', '/webhooks/sample?event=bounced', null,
            [Fixtures::webhookEvent()], WebhookEvent::class,
        ];
        yield 'GET /webhooks/{id}' => [
            static fn(Client $c): mixed => $c->webhooks()->get(5),
            200, 'GET', '/webhooks/5', null,
            $data(Fixtures::webhook()), WebhookSubscription::class,
        ];
        yield 'PATCH /webhooks/{id}' => [
            static fn(Client $c): mixed => $c->webhooks()->update(5, events: [WebhookEventType::DomainVerified], isActive: true),
            200, 'PATCH', '/webhooks/5', ['events' => ['domain.verified'], 'is_active' => true],
            $data(Fixtures::webhook()), WebhookSubscription::class,
        ];
        yield 'DELETE /webhooks/{id}' => [
            static fn(Client $c): mixed => $c->webhooks()->delete(5),
            204, 'DELETE', '/webhooks/5', null,
            null, Deletion::class,
        ];
        yield 'GET /domains' => [
            static fn(Client $c): mixed => $c->domains()->list(),
            200, 'GET', '/domains', null,
            ['data' => [Fixtures::domain()]], Page::class,
        ];
        yield 'POST /domains' => [
            static fn(Client $c): mixed => $c->domains()->create('magaza-ornek.com'),
            201, 'POST', '/domains', ['domain' => 'magaza-ornek.com'],
            $data(Fixtures::domainWithRecords()), DomainWithRecords::class,
        ];
        yield 'GET /domains/{id}' => [
            static fn(Client $c): mixed => $c->domains()->get(12),
            200, 'GET', '/domains/12', null,
            $data(Fixtures::domainWithRecords()), DomainWithRecords::class,
        ];
        yield 'POST /domains/{id}/verify' => [
            static fn(Client $c): mixed => $c->domains()->verify(12),
            200, 'POST', '/domains/12/verify', null,
            $data(Fixtures::domainWithRecords(true)), DomainWithRecords::class,
        ];
        yield 'DELETE /domains/{id}' => [
            static fn(Client $c): mixed => $c->domains()->delete(12),
            204, 'DELETE', '/domains/12', null,
            null, Deletion::class,
        ];
        yield 'POST /webhooks/ecommerce' => [
            static fn(Client $c): mixed => $c->ecommerce()->track(new EcommerceEvent(EcommerceEventType::OrderCompleted, 'ayse@example.com', 'Ayşe', data: ['order_id' => 'A-1001', 'total' => 249.9, 'currency' => 'TRY'])),
            200, 'POST', '/webhooks/ecommerce',
            ['event' => 'order.completed', 'email' => 'ayse@example.com', 'first_name' => 'Ayşe', 'data' => ['order_id' => 'A-1001', 'total' => 249.9, 'currency' => 'TRY']],
            ['ok' => true, 'contact_id' => 42, 'event' => 'order.completed', 'platform' => 'generic', 'enrolled' => 1], EcommerceResult::class,
        ];
        yield 'GET /contacts' => [
            static fn(Client $c): mixed => $c->contacts()->list(3, ContactStatus::Active, 'ayşe', 100),
            200, 'GET', '/contacts?list_id=3&status=active&search=ay%C5%9Fe&per_page=100', null,
            Fixtures::page(Fixtures::contact()), Page::class,
        ];
        yield 'POST /contacts' => [
            static fn(Client $c): mixed => $c->contacts()->upsert(new ContactRequest(
                email: 'ayse@example.com',
                firstName: 'Ayşe',
                customFields: ['plan' => 'pro'],
                listIds: [3, 5],
                consentStatus: ConsentStatus::Granted,
                consentSource: ConsentSource::Form,
                consentAt: new \DateTimeImmutable('2026-10-01T09:00:00+03:00'),
            )),
            201, 'POST', '/contacts',
            [
                'email' => 'ayse@example.com', 'first_name' => 'Ayşe', 'custom_fields' => ['plan' => 'pro'], 'consent_status' => 'onay',
                'consent_source' => 'form', 'consent_at' => '2026-10-01T09:00:00+03:00', 'list_ids' => [3, 5],
            ],
            $data(Fixtures::contact()), Contact::class,
        ];
        yield 'POST /contacts/bulk' => [
            static fn(Client $c): mixed => $c->contacts()->bulkUpsert([new ContactRequest(email: 'ayse@example.com'), ['email' => 'info@example.com', 'city' => 'İzmir']], [3]),
            200, 'POST', '/contacts/bulk',
            ['list_ids' => [3], 'contacts' => [['email' => 'ayse@example.com'], ['email' => 'info@example.com', 'city' => 'İzmir']]],
            ['created' => 1, 'updated' => 0, 'failed' => 1, 'errors' => [['index' => 1, 'email' => 'info@example.com', 'error' => 'invalid_email']]], ContactBulkResult::class,
        ];
        yield 'GET /contacts/{id}' => [
            static fn(Client $c): mixed => $c->contacts()->get(42),
            200, 'GET', '/contacts/42', null,
            $data(Fixtures::contact()), Contact::class,
        ];
        yield 'PUT /contacts/{id}' => [
            static fn(Client $c): mixed => $c->contacts()->update(42, new ContactRequest(city: 'İzmir', status: ContactStatus::Unsubscribed)),
            200, 'PUT', '/contacts/42', ['city' => 'İzmir', 'status' => 'unsubscribed'],
            $data(Fixtures::contact()), Contact::class,
        ];
        yield 'DELETE /contacts/{id}' => [
            static fn(Client $c): mixed => $c->contacts()->delete(42),
            200, 'DELETE', '/contacts/42', null,
            ['data' => ['deleted' => true, 'id' => 42]], Deletion::class,
        ];
        yield 'GET /lists' => [
            static fn(Client $c): mixed => $c->lists()->list('bülten', 10, 3),
            200, 'GET', '/lists?search=b%C3%BClten&per_page=10&page=3', null,
            Fixtures::page(Fixtures::mailingList(), 3, 3), Page::class,
        ];
        yield 'POST /lists' => [
            static fn(Client $c): mixed => $c->lists()->create('Bülten', isTacirList: true),
            201, 'POST', '/lists', ['name' => 'Bülten', 'is_tacir_list' => true],
            $data(Fixtures::mailingList()), MailingList::class,
        ];
        yield 'GET /lists/{id}' => [
            static fn(Client $c): mixed => $c->lists()->get(3),
            200, 'GET', '/lists/3', null,
            $data(Fixtures::mailingList()), MailingList::class,
        ];
        yield 'PUT /lists/{id}' => [
            static fn(Client $c): mixed => $c->lists()->update(3, ['name' => 'Bülten 2', 'description' => null]),
            200, 'PUT', '/lists/3', ['name' => 'Bülten 2', 'description' => null],
            $data(Fixtures::mailingList()), MailingList::class,
        ];
        yield 'DELETE /lists/{id}' => [
            static fn(Client $c): mixed => $c->lists()->delete(3),
            200, 'DELETE', '/lists/3', null,
            ['data' => ['deleted' => true, 'id' => 3]], Deletion::class,
        ];
        yield 'GET /segments' => [
            static fn(Client $c): mixed => $c->segments()->list('aktif'),
            200, 'GET', '/segments?search=aktif', null,
            Fixtures::page(Fixtures::segment()), Page::class,
        ];
        yield 'GET /segments/{id}' => [
            static fn(Client $c): mixed => $c->segments()->get(9),
            200, 'GET', '/segments/9', null,
            $data(Fixtures::segment()), Segment::class,
        ];
        yield 'GET /campaigns' => [
            static fn(Client $c): mixed => $c->campaigns()->list(CampaignStatus::UnderReview, perPage: 5),
            200, 'GET', '/campaigns?status=under_review&per_page=5', null,
            Fixtures::page(Fixtures::campaign()), Page::class,
        ];
        yield 'POST /campaigns' => [
            static fn(Client $c): mixed => $c->campaigns()->createDraft(new CampaignRequest(
                name: 'Kasım bülteni',
                subject: 'Kasım fırsatları',
                fromEmail: 'bulten@example.com',
                fromName: 'Kırtasiye Dünyası',
                messageType: MessageType::Marketing,
                listIds: [3],
            )),
            201, 'POST', '/campaigns',
            ['name' => 'Kasım bülteni', 'subject' => 'Kasım fırsatları', 'from_email' => 'bulten@example.com', 'from_name' => 'Kırtasiye Dünyası', 'message_type' => 'marketing', 'list_ids' => [3]],
            $data(Fixtures::campaign()), Campaign::class,
        ];
        yield 'GET /campaigns/{id}' => [
            static fn(Client $c): mixed => $c->campaigns()->get(12),
            200, 'GET', '/campaigns/12', null,
            $data(Fixtures::campaign()), Campaign::class,
        ];
        yield 'PUT /campaigns/{id}' => [
            static fn(Client $c): mixed => $c->campaigns()->update(12, ['subject' => 'Yaz indirimi başladı', 'preview_text' => null]),
            200, 'PUT', '/campaigns/12', ['subject' => 'Yaz indirimi başladı', 'preview_text' => null],
            $data(Fixtures::campaign()), Campaign::class,
        ];
        yield 'DELETE /campaigns/{id}' => [
            static fn(Client $c): mixed => $c->campaigns()->delete(12),
            200, 'DELETE', '/campaigns/12', null,
            ['data' => ['deleted' => true, 'id' => 12]], Deletion::class,
        ];
    }

    /**
     * @param \Closure(Client): mixed $call
     * @param array<mixed>|null       $body
     */
    #[Test]
    #[DataProvider('operations')]
    public function itSendsTheDocumentedRequestAndReturnsATypedResult(
        \Closure $call,
        int $status,
        string $method,
        string $pathAndQuery,
        ?array $body,
        mixed $response,
        string $type,
    ): void {
        if ($response === null) {
            $this->mock->raw($status, '', ['X-Request-Id' => 'req_42']);
        } else {
            $this->mock->json($status, $response, ['X-Request-Id' => 'req_42']);
        }

        $result = $call($this->client());

        self::assertSame(1, $this->mock->count());
        // Retries are disabled and no key was given: no Idempotency-Key anywhere.
        self::assertRequest($this->mock->last(), $method, $pathAndQuery, $body, idempotencyKey: false);
        self::assertStringStartsWith('sendertr-php/', $this->mock->last()->getHeaderLine('User-Agent'));

        if ($type === 'list') {
            self::assertIsArray($result);
            self::assertNotSame([], $result);

            return;
        }

        if (!class_exists($type)) {
            self::fail(\sprintf('Unknown result type %s.', $type));
        }
        self::assertInstanceOf($type, $result);
        if ($result instanceof Page) {
            self::assertCount(1, $result);
            self::assertSame('req_42', $result->result()->requestId);
            self::assertIsObject($result->items()[0]);
        } else {
            self::assertTrue(property_exists($result, 'requestId'));
            self::assertSame('req_42', $result->requestId);
        }
    }

    /**
     * A 2xx response that does not match the schema shape is reported, not guessed at.
     *
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('objectOperations')]
    public function aResponseOfTheWrongShapeThrows(\Closure $call, int $status): void
    {
        $this->mock->json($status, ['unexpected', 'list']);

        $this->expectException(\SenderTR\Exception\SenderTRException::class);
        $this->expectExceptionMessageMatches('/unexpected response/');

        $call($this->client());
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed, int}>
     */
    public static function objectOperations(): iterable
    {
        foreach (self::operations() as $name => $operation) {
            if ($operation[6] !== Page::class && $operation[6] !== 'list' && $operation[5] !== null) {
                yield $name => [$operation[0], $operation[1]];
            }
        }
    }
}
