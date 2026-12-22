<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SenderTR\Client;
use SenderTR\Enum;
use SenderTR\Message;
use SenderTR\Model;
use SenderTR\Resource;
use SenderTR\Response\PageMeta;
use SenderTR\Response\Warning;
use SenderTR\Testing\FakeHttpClientFactory;
use SenderTR\Tests\Resource\OperationsTest;
use SenderTR\Webhook;

/**
 * Checks the SDK against the recorded spec snapshot
 * (resources/openapi/<Client::API_SPEC_VERSION>.json): operations, response
 * DTO fields, enum values and request fields. A spec update that the SDK does
 * not follow yet makes these tests fail.
 */
final class SpecConformanceTest extends TestCase
{
    /**
     * Operations of the spec that the SDK deliberately does not implement.
     */
    private const array NOT_IMPLEMENTED = [
        'POST /email/send' => 'alias of POST /send',
        'POST /email/batch' => 'alias of POST /send/batch',
        'POST /email/verify' => 'alias of POST /verify',
        'GET /account' => 'alias of GET /me',
        'POST /webhooks/ecommerce/{token}' => 'key-in-URL endpoint for store platforms, no X-Api-Key',
    ];

    /**
     * Component schemas that have no response DTO or field list of their own.
     */
    private const array SCHEMAS_WITHOUT_A_DTO = [
        'Attachment' => 'request part, Message\Attachment',
        'BatchMessage' => 'subset of SendRequest without cc, bcc and attachments',
        'BatchRequest' => 'built by Messages::sendBatch()',
        'BatchResultAccepted' => 'SendAccepted fields, mapped by Message\BatchResult',
        'CampaignList' => 'list envelope, Response\Page',
        'ContactBulkRequest' => 'built by Contacts::bulkUpsert()',
        'ContactList' => 'list envelope, Response\Page',
        'DomainList' => 'list envelope, Response\Page',
        'Error' => 'mapped to exceptions',
        'ShortError' => 'mapped to exceptions',
        'MailingListCreate' => 'named arguments of Lists::create()',
        'MailingListItem' => 'envelope of MailingList',
        'MailingListList' => 'list envelope, Response\Page',
        'MessageList' => 'list envelope, Response\Page',
        'RecipientForgetRequest' => 'argument of Recipients::forget()',
        'RemovalRequestCreate' => 'arguments of Suppressions::requestRemoval()',
        'RemovalRequestList' => 'list envelope, Response\Page',
        'SegmentCondition' => 'part of Segment::$rules, an array',
        'SegmentRuleGroup' => 'part of Segment::$rules, an array',
        'SegmentItem' => 'envelope of Segment',
        'SegmentList' => 'list envelope, Response\Page',
        'SuppressionCreate' => 'arguments of Suppressions::create()',
        'SuppressionList' => 'list envelope, Response\Page',
        'TemplateDeleted' => 'mapped by Model\Deletion',
        'Deleted' => 'mapped by Model\Deletion',
        'TemplateList' => 'list envelope, Response\Page',
        'VerifyRequest' => 'argument of Client::verify()',
        'VerifyBulkRequest' => 'argument of Client::verifyBulk()',
        'VerifyBulkResult' => 'returned as list<VerificationResult>',
        'WebhookSample' => 'list of WebhookEvent',
        'WebhookSubscriptionCreate' => 'arguments of Webhooks::create()',
        'WebhookSubscriptionUpdate' => 'arguments of Webhooks::update()',
        'WebhookSubscriptionList' => 'list envelope, Response\Page',
    ];

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    /**
     * @return array<string, mixed>
     */
    private static function spec(): array
    {
        if (self::$spec === null) {
            $path = \dirname(__DIR__, 2) . '/resources/openapi/' . Client::API_SPEC_VERSION . '.json';
            $spec = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($spec);
            /** @var array<string, mixed> $spec */
            self::$spec = $spec;
        }

        return self::$spec;
    }

    /**
     * Resolves a JSON pointer such as "#/components/schemas/Message/properties/status".
     */
    private static function at(string $pointer): mixed
    {
        $node = self::spec();
        foreach (explode('/', ltrim($pointer, '#/')) as $part) {
            $part = str_replace(['~1', '~0'], ['/', '~'], $part);
            self::assertIsArray($node, $pointer);
            self::assertArrayHasKey($part, $node, $pointer);
            $node = $node[$part];
        }

        return $node;
    }

    /**
     * @return list<string>
     */
    private static function specOperations(): array
    {
        $operations = [];
        $paths = self::at('#/paths');
        self::assertIsArray($paths);
        foreach ($paths as $path => $item) {
            self::assertIsArray($item);
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
                if (isset($item[$method])) {
                    $operations[] = strtoupper($method) . ' ' . $path;
                }
            }
        }
        sort($operations);

        return $operations;
    }

    #[Test]
    public function theSnapshotIsTheVersionTheSdkImplements(): void
    {
        self::assertSame(Client::API_SPEC_VERSION, self::at('#/info/version'));
        self::assertSame('https://api.sendertr.com/v1', self::at('#/servers/0/url'));
    }

    #[Test]
    public function everyOperationIsImplementedOrDeliberatelyLeftOut(): void
    {
        $tested = array_keys(iterator_to_array(OperationsTest::operations()));
        sort($tested);
        $expected = array_values(array_diff(self::specOperations(), array_keys(self::NOT_IMPLEMENTED)));

        self::assertSame($expected, $tested, 'OperationsTest must cover exactly the implemented spec operations.');
        self::assertSame([], array_diff(array_keys(self::NOT_IMPLEMENTED), self::specOperations()), 'NOT_IMPLEMENTED lists an operation the spec no longer has.');

        $fake = array_keys(FakeHttpClientFactory::DEFAULT_STATUS);
        sort($fake);
        self::assertSame($expected, $fake, 'FakeHttpClientFactory must answer exactly the implemented operations.');
    }

    #[Test]
    public function fakeDefaultStatusesAreDocumentedStatuses(): void
    {
        foreach (FakeHttpClientFactory::DEFAULT_STATUS as $operation => $status) {
            [$method, $path] = explode(' ', $operation, 2);
            $responses = self::at('#/paths/' . str_replace('/', '~1', $path) . '/' . strtolower($method) . '/responses');
            self::assertIsArray($responses);
            self::assertArrayHasKey((string) $status, $responses, $operation);
        }
    }

    /**
     * Response schemas (JSON pointer) and the DTO that maps them; renamed
     * properties are given as spec name => parameter name.
     *
     * @return iterable<string, array{string, class-string, array<string, string>}>
     */
    public static function responseSchemas(): iterable
    {
        $s = '#/components/schemas/';

        yield 'SendAccepted' => [$s . 'SendAccepted', Message\SendResponse::class, []];
        yield 'SendRecipient' => [$s . 'SendRecipient', Message\SendRecipient::class, []];
        yield 'BatchResponse' => [$s . 'BatchResponse', Message\BatchResponse::class, []];
        yield 'BatchResultRejected (own part)' => [$s . 'BatchResultRejected/allOf/0', Message\BatchResult::class, []];
        yield 'MessageEvent' => [$s . 'MessageEvent', Message\MessageEvent::class, []];
        yield 'Message' => [$s . 'Message', Message\Message::class, []];
        yield 'MessageCancelled' => [$s . 'MessageCancelled', Message\MessageCancellation::class, []];
        yield 'RecipientForgetResult' => [$s . 'RecipientForgetResult', Message\RecipientForgetResult::class, []];
        yield 'PageMeta' => [$s . 'PageMeta', PageMeta::class, []];
        yield 'TemplateSummary' => [$s . 'TemplateSummary', Model\TemplateSummary::class, []];
        yield 'Template' => [$s . 'Template', Model\Template::class, []];
        yield 'Template.variables[]' => [$s . 'Template/properties/variables/items', Model\TemplateVariable::class, ['default' => 'defaultValue']];
        yield 'Template.versions[]' => [$s . 'Template/properties/versions/items', Model\TemplateVersion::class, []];
        yield 'ContentCheckResult' => [$s . 'ContentCheckResult', Model\ContentCheckResult::class, ['filtre' => 'filter']];
        yield 'ContentCheckResult.checks[]' => [$s . 'ContentCheckResult/properties/checks/items', Model\ContentCheckItem::class, []];
        yield 'VerificationResult' => [$s . 'VerificationResult', Model\VerificationResult::class, ['kod' => 'code']];
        yield 'Account.account' => [$s . 'Account/properties/account', Model\Account::class, []];
        yield 'Account.credits' => [$s . 'Account/properties/credits', Model\Account::class, ['balance' => 'creditBalance', 'expires_at' => 'creditsExpireAt', 'lots' => 'creditLots']];
        yield 'Account (top level)' => [$s . 'Account', Model\Account::class, ['account' => 'id', 'credits' => 'creditBalance']];
        yield 'Account.plan' => [$s . 'Account/properties/plan', Model\AccountPlan::class, []];
        yield 'Account.limits' => [$s . 'Account/properties/limits', Model\AccountLimits::class, []];
        yield 'Account.usage' => [$s . 'Account/properties/usage', Model\AccountUsage::class, []];
        yield 'Stats' => [$s . 'Stats', Model\Stats::class, []];
        yield 'Stats.transactional' => [$s . 'Stats/properties/transactional', Model\TransactionalStats::class, []];
        yield 'Stats.transactional.rates' => [$s . 'Stats/properties/transactional/properties/rates', Model\StatsRates::class, []];
        yield 'SendWarning' => [$s . 'SendWarning', Warning::class, []];
        yield 'QueryWarning' => [$s . 'QueryWarning', Warning::class, []];
        yield 'VerifyWarning' => [$s . 'VerifyWarning', Warning::class, []];
        yield 'VerifyBulkWarning' => [$s . 'VerifyBulkWarning', Warning::class, []];
        yield 'WebhookWarning' => [$s . 'WebhookWarning', Warning::class, []];
        yield 'ContactWarning' => [$s . 'ContactWarning', Warning::class, []];
        yield 'ContactBulkWarning' => [$s . 'ContactBulkWarning', Warning::class, []];
        yield 'VerifyBulkItem' => [$s . 'VerifyBulkItem', Model\VerificationResult::class, ['kod' => 'code']];
        yield 'ContactItem' => [$s . 'ContactItem', Model\Contact::class, ['data' => 'id']];
        yield 'CampaignItem' => [$s . 'CampaignItem', Model\Campaign::class, ['data' => 'id']];
        yield 'WebhookSubscriptionCreatedResponse' => [$s . 'WebhookSubscriptionCreatedResponse', Model\WebhookSubscription::class, ['data' => 'id']];
        yield 'WebhookSubscriptionExisting' => [$s . 'WebhookSubscriptionExisting', Model\WebhookSubscription::class, ['data' => 'id']];
        yield 'WebhookSubscriptionResponse' => [$s . 'WebhookSubscriptionResponse', Model\WebhookSubscription::class, ['data' => 'id']];
        yield 'WebhookCampaignEventData' => [$s . 'WebhookCampaignEventData', Webhook\WebhookEventData::class, []];
        yield 'WebhookDomainEventData' => [$s . 'WebhookDomainEventData', Webhook\WebhookEventData::class, []];
        yield 'Account.credits.lots[]' => [$s . 'Account/properties/credits/properties/lots/items', Model\CreditLot::class, []];
        yield 'Suppression' => [$s . 'Suppression', Model\Suppression::class, []];
        yield 'RemovalRequest' => [$s . 'RemovalRequest', Model\RemovalRequest::class, []];
        yield 'SuppressionRemoved.data' => [$s . 'SuppressionRemoved/properties/data', Model\SuppressionRemoval::class, []];
        yield 'WebhookSubscription' => [$s . 'WebhookSubscription', Model\WebhookSubscription::class, []];
        yield 'WebhookSubscriptionCreated (own part)' => [$s . 'WebhookSubscriptionCreated/allOf/1', Model\WebhookSubscription::class, []];
        yield 'WebhookEvent' => [$s . 'WebhookEvent', Webhook\WebhookEvent::class, []];
        yield 'WebhookEventData' => [$s . 'WebhookEventData', Webhook\WebhookEventData::class, []];
        yield 'Domain' => [$s . 'Domain', Model\Domain::class, []];
        yield 'Domain.checks' => [$s . 'Domain/properties/checks', Model\DomainChecks::class, []];
        yield 'Domain.young' => [$s . 'Domain/properties/young', Model\DomainYoung::class, []];
        yield 'DomainRecord' => [$s . 'DomainRecord', Model\DomainRecord::class, []];
        yield 'DomainWithRecords (Domain part)' => [$s . 'Domain', Model\DomainWithRecords::class, []];
        yield 'DomainWithRecords (own part)' => [$s . 'DomainWithRecords/allOf/1', Model\DomainWithRecords::class, []];
        yield 'ListRef' => [$s . 'ListRef', Model\ListRef::class, []];
        yield 'Contact' => [$s . 'Contact', Model\Contact::class, []];
        yield 'ContactBulkResult' => [$s . 'ContactBulkResult', Model\ContactBulkResult::class, []];
        yield 'ContactBulkResult.errors[]' => [$s . 'ContactBulkResult/properties/errors/items', Model\ContactBulkError::class, []];
        yield 'MailingList' => [$s . 'MailingList', Model\MailingList::class, []];
        yield 'Segment' => [$s . 'Segment', Model\Segment::class, []];
        yield 'CampaignStats' => [$s . 'CampaignStats', Model\CampaignStats::class, []];
        yield 'Campaign' => [$s . 'Campaign', Model\Campaign::class, []];
        yield 'EcommerceResult' => [$s . 'EcommerceResult', Model\EcommerceResult::class, []];
        yield 'EcommerceResult.order' => [$s . 'EcommerceResult/properties/order', Model\EcommerceOrder::class, []];
    }

    /**
     * @param class-string          $class
     * @param array<string, string> $renamed
     */
    #[Test]
    #[DataProvider('responseSchemas')]
    public function everyResponsePropertyHasADtoField(string $pointer, string $class, array $renamed): void
    {
        $schema = self::at($pointer);
        self::assertIsArray($schema);
        self::assertIsArray($schema['properties'] ?? null, $pointer . ' has no properties');

        $constructor = (new \ReflectionClass($class))->getConstructor();
        self::assertNotNull($constructor);
        $parameters = array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $constructor->getParameters());

        foreach (array_keys($schema['properties']) as $property) {
            $name = $renamed[$property] ?? lcfirst(str_replace('_', '', ucwords((string) $property, '_')));
            self::assertContains($name, $parameters, \sprintf('%s.%s has no %s::$%s', $pointer, $property, $class, $name));
        }
    }

    /**
     * @return iterable<string, array{class-string<\BackedEnum>, string}>
     */
    public static function enums(): iterable
    {
        $s = '#/components/schemas/';

        yield 'MessageStatus' => [Enum\MessageStatus::class, $s . 'Message/properties/status'];
        yield 'MessageStatus (filter)' => [Enum\MessageStatus::class, '#/paths/~1messages/get/parameters/0/schema'];
        yield 'MessageEventType' => [Enum\MessageEventType::class, $s . 'MessageEvent/properties/event'];
        yield 'WebhookEventType' => [Enum\WebhookEventType::class, $s . 'WebhookEvent/properties/event'];
        yield 'WebhookEventType (subscription)' => [Enum\WebhookEventType::class, $s . 'WebhookSubscriptionCreate/properties/events/items'];
        yield 'WebhookEventType (update)' => [Enum\WebhookEventType::class, $s . 'WebhookSubscriptionUpdate/properties/events/items'];
        yield 'WebhookEventType (sample)' => [Enum\WebhookEventType::class, '#/paths/~1webhooks~1sample/get/parameters/0/schema'];
        yield 'VerificationStatus (bulk)' => [Enum\VerificationStatus::class, $s . 'VerifyBulkItem/properties/result'];
        yield 'SuppressionReason' => [Enum\SuppressionReason::class, $s . 'Suppression/properties/reason'];
        yield 'SuppressionReason (filter)' => [Enum\SuppressionReason::class, '#/paths/~1suppressions/get/parameters/1/schema'];
        yield 'SuppressionSource' => [Enum\SuppressionSource::class, $s . 'Suppression/properties/source'];
        yield 'RemovalRequestStatus' => [Enum\RemovalRequestStatus::class, $s . 'RemovalRequest/properties/status'];
        yield 'ContactStatus' => [Enum\ContactStatus::class, $s . 'ContactUpdate/properties/status'];
        yield 'ConsentStatus' => [Enum\ConsentStatus::class, $s . 'Contact/properties/consent_status'];
        yield 'ConsentSource' => [Enum\ConsentSource::class, $s . 'ContactUpsert/properties/consent_source'];
        yield 'CampaignStatus' => [Enum\CampaignStatus::class, $s . 'Campaign/properties/status'];
        yield 'MessageType' => [Enum\MessageType::class, $s . 'Campaign/properties/message_type'];
        yield 'VerificationStatus' => [Enum\VerificationStatus::class, $s . 'VerificationResult/properties/result'];
        yield 'EcommerceEventType' => [Enum\EcommerceEventType::class, $s . 'EcommerceEvent/properties/event'];
        yield 'Priority' => [Enum\Priority::class, $s . 'SendRequest/properties/priority'];
    }

    /**
     * @param class-string<\BackedEnum> $enum
     */
    #[Test]
    #[DataProvider('enums')]
    public function enumsMatchTheSpec(string $enum, string $pointer): void
    {
        $schema = self::at($pointer);
        self::assertIsArray($schema);
        self::assertIsArray($schema['enum'] ?? null, $pointer . ' has no enum');

        $values = array_map(static fn(\BackedEnum $case): int|string => $case->value, $enum::cases());
        $specValues = array_values(array_filter($schema['enum'], static fn(mixed $value): bool => $value !== null));
        sort($values);
        sort($specValues);

        self::assertSame($specValues, $values);
    }

    /**
     * Field lists that resources accept for array request bodies.
     *
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function requestFieldLists(): iterable
    {
        $s = '#/components/schemas/';

        yield 'POST /templates' => [Resource\Templates::class, 'CREATE_FIELDS', $s . 'TemplateCreateRequest'];
        yield 'PUT /templates/{key}' => [Resource\Templates::class, 'VERSION_FIELDS', $s . 'TemplateVersionRequest'];
        yield 'POST /contacts' => [Resource\Contacts::class, 'UPSERT_FIELDS', $s . 'ContactUpsert'];
        yield 'PUT /contacts/{id}' => [Resource\Contacts::class, 'UPDATE_FIELDS', $s . 'ContactUpdate'];
        yield 'PUT /lists/{id}' => [Resource\Lists::class, 'UPDATE_FIELDS', $s . 'MailingListUpdate'];
        yield 'POST /campaigns' => [Resource\Campaigns::class, 'CREATE_FIELDS', $s . 'CampaignCreate'];
        yield 'PUT /campaigns/{id}' => [Resource\Campaigns::class, 'UPDATE_FIELDS', $s . 'CampaignUpdate'];
        yield 'POST /webhooks/ecommerce' => [Resource\Ecommerce::class, 'FIELDS', $s . 'EcommerceEvent'];
        yield 'POST /check/content' => [Client::class, 'CONTENT_CHECK_FIELDS', $s . 'ContentCheckRequest'];
    }

    /**
     * @param class-string $class
     */
    #[Test]
    #[DataProvider('requestFieldLists')]
    public function acceptedRequestFieldsAreTheSchemaProperties(string $class, string $constant, string $pointer): void
    {
        $schema = self::at($pointer);
        self::assertIsArray($schema);
        self::assertIsArray($schema['properties'] ?? null);

        $fields = (new \ReflectionClassConstant($class, $constant))->getValue();
        self::assertIsArray($fields);
        $expected = array_keys($schema['properties']);
        sort($expected);
        sort($fields);

        self::assertSame($expected, $fields);
    }

    /**
     * Fully populated request DTOs only send properties of their schema.
     *
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function requestBodies(): iterable
    {
        $s = '#/components/schemas/';
        $at = new \DateTimeImmutable('2026-11-10T10:00:00+03:00');
        $template = new Model\TemplateRequest('a1', 'N', 'S', '<p>h</p>', 't', 'f@example.com', 'F', 'r@example.com');
        $contact = new Model\ContactRequest(
            'a@example.com',
            'A',
            'Y',
            '+905550000000',
            'İzmir',
            ['k' => 'v'],
            [1],
            Enum\ConsentStatus::Granted,
            Enum\ConsentSource::Api,
            $at,
            'ref',
        );

        yield 'TemplateCreateRequest' => [$template->toCreateArray(), $s . 'TemplateCreateRequest'];
        yield 'TemplateVersionRequest' => [$template->toVersionArray(), $s . 'TemplateVersionRequest'];
        yield 'ContactUpsert' => [$contact->toUpsertArray(), $s . 'ContactUpsert'];
        yield 'ContactUpdate' => [
            (new Model\ContactRequest(email: 'a@example.com', city: 'İzmir', status: Enum\ContactStatus::Active))->toUpdateArray(),
            $s . 'ContactUpdate',
        ];
        yield 'CampaignCreate' => [
            (new Model\CampaignRequest('N', 'S', 'f@example.com', 'F', 'r@example.com', '<p>h</p>', Enum\MessageType::Marketing, 3, [1], [2], 'P', 4))->toArray(),
            $s . 'CampaignCreate',
        ];
        yield 'ContentCheckRequest' => [
            (new Model\ContentCheckRequest('S', '<p>h</p>', 't', 'f@example.com', 'F', 'r@example.com', 'to@example.com'))->toArray(),
            $s . 'ContentCheckRequest',
        ];
        yield 'EcommerceEvent' => [
            (new Model\EcommerceEvent(Enum\EcommerceEventType::OrderCreated, 'a@example.com', 'A', 'Y', ['order_id' => '1']))->toArray(),
            $s . 'EcommerceEvent',
        ];
        yield 'DomainCreate' => [['domain' => 'magaza-ornek.com'], $s . 'DomainCreate'];
        yield 'SendRequest' => [
            Message\SendRequest::fromArray([
                'to' => 'a@example.com', 'subject' => 'S', 'html' => '<p>h</p>', 'text' => 't', 'template' => 'a1', 'variables' => ['k' => 'v'],
                'from_email' => 'f@example.com', 'from_name' => 'F', 'reply_to' => 'r@example.com', 'headers' => ['X-A' => 'b'],
                'tags' => ['t'], 'metadata' => ['k' => 1], 'track_opens' => true, 'track_clicks' => false, 'priority' => 'critical',
                'expires_in' => 3600, 'send_at' => '2026-11-10T10:00:00+03:00', 'cc' => ['c@example.com'], 'bcc' => ['b@example.com'],
                'attachments' => [['filename' => 'a.txt', 'content' => base64_encode('a'), 'content_type' => 'text/plain']],
            ])->toArray(),
            $s . 'SendRequest',
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('requestBodies')]
    public function requestDtosSendOnlySchemaProperties(array $body, string $pointer): void
    {
        $schema = self::at($pointer);
        self::assertIsArray($schema);
        self::assertIsArray($schema['properties'] ?? null);

        self::assertSame([], array_diff(array_keys($body), array_keys($schema['properties'])));
        $required = $schema['required'] ?? [];
        self::assertIsArray($required);
        foreach ($required as $field) {
            self::assertIsString($field);
            self::assertArrayHasKey($field, $body, $pointer . ' requires ' . $field);
        }
    }

    #[Test]
    public function everyComponentSchemaIsCheckedOrDeliberatelyLeftOut(): void
    {
        $pointers = [];
        foreach (self::responseSchemas() as [$pointer]) {
            $pointers[] = $pointer;
        }
        foreach (self::requestFieldLists() as [, , $pointer]) {
            $pointers[] = $pointer;
        }
        foreach (self::requestBodies() as [, $pointer]) {
            $pointers[] = $pointer;
        }
        $checked = array_map(static fn(string $pointer): string => explode('/', $pointer)[3], $pointers);

        $schemas = self::at('#/components/schemas');
        self::assertIsArray($schemas);
        $names = array_map(strval(...), array_keys($schemas));

        self::assertSame([], array_values(array_diff($names, $checked, array_keys(self::SCHEMAS_WITHOUT_A_DTO))), 'Schemas the SDK does not follow.');
        self::assertSame([], array_values(array_diff(array_keys(self::SCHEMAS_WITHOUT_A_DTO), $names)), 'SCHEMAS_WITHOUT_A_DTO lists a schema the spec no longer has.');
    }

    #[Test]
    public function everyQueryParameterIsAnArgumentOfItsMethod(): void
    {
        $methods = [
            '/messages' => [Resource\Messages::class, 'list'],
            '/stats' => [Resource\Messages::class, 'stats'],
            '/suppressions' => [Resource\Suppressions::class, 'list'],
            '/suppressions/removal-requests' => [Resource\Suppressions::class, 'removalRequests'],
            '/webhooks/sample' => [Resource\Webhooks::class, 'samples'],
            '/contacts' => [Resource\Contacts::class, 'list'],
            '/lists' => [Resource\Lists::class, 'list'],
            '/segments' => [Resource\Segments::class, 'list'],
            '/campaigns' => [Resource\Campaigns::class, 'list'],
        ];
        $renamed = ['to_date' => 'toDate', 'per_page' => 'perPage', 'list_id' => 'listId'];
        $paths = self::at('#/paths');
        self::assertIsArray($paths);

        foreach ($paths as $path => $item) {
            self::assertIsArray($item);
            $get = $item['get'] ?? null;
            if (!\is_array($get) || !\is_array($get['parameters'] ?? null)) {
                continue;
            }
            foreach ($get['parameters'] as $parameter) {
                self::assertIsArray($parameter);
                if (\is_string($parameter['$ref'] ?? null)) {
                    $parameter = self::at($parameter['$ref']);
                    self::assertIsArray($parameter);
                }
                if (($parameter['in'] ?? null) !== 'query') {
                    continue;
                }
                $name = $parameter['name'] ?? null;
                self::assertIsString($name);
                self::assertArrayHasKey($path, $methods, 'GET ' . $path . ' takes query parameters.');
                $arguments = array_map(
                    static fn(\ReflectionParameter $p): string => $p->getName(),
                    (new \ReflectionMethod($methods[$path][0], $methods[$path][1]))->getParameters(),
                );
                self::assertContains($renamed[$name] ?? $name, $arguments, \sprintf('GET %s?%s', $path, $name));
            }
        }
    }

    #[Test]
    public function theWebhookSignatureFormatIsTheDocumentedOne(): void
    {
        $parameters = self::at('#/webhooks/epostaOlayi/post/parameters');
        self::assertIsArray($parameters);
        $pattern = null;
        foreach ($parameters as $parameter) {
            if (\is_array($parameter) && ($parameter['name'] ?? null) === Webhook\WebhookSignature::HEADER && \is_array($parameter['schema'] ?? null)) {
                $pattern = $parameter['schema']['pattern'] ?? null;
            }
        }
        self::assertIsString($pattern);
        self::assertMatchesRegularExpression('/' . $pattern . '/', Webhook\WebhookSignature::sign('secret', '{}', 1_762_000_000));
    }
}
