<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SenderTR\Client;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Message\Attachment;
use SenderTR\Message\SendRequest;
use SenderTR\Model\ContactRequest;
use SenderTR\Model\ContentCheckRequest;
use SenderTR\Model\TemplateRequest;
use SenderTR\Tests\Support\SdkTestCase;

/**
 * Client-side checks derived from the spec's request schemas: they throw
 * InvalidArgumentException before any request is sent.
 */
final class RequestValidationTest extends SdkTestCase
{
    /**
     * @return iterable<string, array{\Closure(Client): mixed, string}>
     */
    public static function invalidCalls(): iterable
    {
        $withCc = new SendRequest(to: 'a@example.com', subject: 'S', text: 'T', cc: ['c@example.com']);
        $withAttachment = new SendRequest(to: 'a@example.com', subject: 'S', text: 'T', attachments: [Attachment::fromContent('a', 'a.txt')]);

        yield 'batch message with cc' => [static fn(Client $c): mixed => $c->messages()->sendBatch([$withCc]), 'Batch message 0 sets cc'];
        yield 'batch defaults with bcc' => [
            static fn(Client $c): mixed => $c->messages()->sendBatch([new SendRequest(to: 'a@example.com')], new SendRequest(bcc: ['b@example.com'])),
            'The batch defaults sets bcc',
        ];
        yield 'sendToEach with attachments' => [static fn(Client $c): mixed => $c->messages()->sendToEach($withAttachment, ['a@example.com']), 'sets attachments'];
        yield 'template key pattern' => [static fn(Client $c): mixed => $c->templates()->get('Sipariş Alındı'), 'template key must match'];
        yield 'one-character template key' => [static fn(Client $c): mixed => $c->templates()->delete('k'), 'template key must match'];
        yield 'template create without html or text' => [
            static fn(Client $c): mixed => $c->templates()->create(new TemplateRequest(key: 'k1', name: 'N', subject: 'S')),
            '"html" or "text"',
        ];
        yield 'template create without name' => [static fn(Client $c): mixed => $c->templates()->create(new TemplateRequest(key: 'k1', subject: 'S', html: 'h')), 'needs "name"'];
        yield 'unknown template field' => [static fn(Client $c): mixed => $c->templates()->newVersion('k1', ['body' => 'x']), 'does not accept the field(s) body'];
        yield 'contacts per_page' => [static fn(Client $c): mixed => $c->contacts()->list(perPage: 101), 'per_page must be between 1 and 100'];
        yield 'suppressions per_page' => [static fn(Client $c): mixed => $c->suppressions()->list(perPage: 501), 'per_page must be between 1 and 500'];
        yield 'removal requests per_page' => [static fn(Client $c): mixed => $c->suppressions()->removalRequests(perPage: 201), 'per_page must be between 1 and 200'];
        yield 'page zero' => [static fn(Client $c): mixed => $c->campaigns()->list(page: 0), 'page must be a positive integer'];
        yield 'since date format' => [static fn(Client $c): mixed => $c->suppressions()->list(since: '01.10.2026'), 'since must be a date in Y-m-d format'];
        yield 'upsert without email' => [static fn(Client $c): mixed => $c->contacts()->upsert(new ContactRequest(city: 'İzmir')), 'needs "email"'];
        yield 'upsert with status' => [
            static fn(Client $c): mixed => $c->contacts()->upsert(new ContactRequest(email: 'a@example.com', status: \SenderTR\Enum\ContactStatus::Active)),
            'can only be changed with contacts()->update()',
        ];
        yield 'bulk upsert without email' => [static fn(Client $c): mixed => $c->contacts()->bulkUpsert([['city' => 'x']]), 'needs "email" for every contact'];
        yield 'bulk upsert above 1000' => [
            static fn(Client $c): mixed => $c->contacts()->bulkUpsert(array_fill(0, 1001, ['email' => 'a@example.com'])),
            'needs 1 to 1000 item(s), 1001 given',
        ];
        yield 'empty bulk upsert' => [static fn(Client $c): mixed => $c->contacts()->bulkUpsert([]), 'needs 1 to 1000 item(s), 0 given'];
        yield 'verify bulk above 100' => [static fn(Client $c): mixed => $c->verifyBulk(array_fill(0, 101, 'a@example.com')), 'needs 1 to 100 item(s), 101 given'];
        yield 'removal request without a reason' => [static fn(Client $c): mixed => $c->suppressions()->requestRemoval('a@example.com', ''), 'at least 10 characters'];
        yield 'removal request with a short note' => [static fn(Client $c): mixed => $c->suppressions()->requestRemoval('a@example.com', '  düzeldi '), 'at least 10 characters'];
        yield 'empty webhook events' => [static fn(Client $c): mixed => $c->webhooks()->create('https://example.com/h', []), 'non-empty list of events'];
        yield 'unknown list field' => [static fn(Client $c): mixed => $c->lists()->update(3, ['member_count' => 1]), 'does not accept the field(s) member_count'];
        yield 'unknown campaign field' => [static fn(Client $c): mixed => $c->campaigns()->createDraft(['list_id' => 3]), 'does not accept the field(s) list_id'];
        yield 'unknown content-check field' => [static fn(Client $c): mixed => $c->checkContent(['subject' => 'S', 'body' => 'x']), 'does not accept the field(s) body'];
        yield 'content check without html or text' => [static fn(Client $c): mixed => $c->checkContent(new ContentCheckRequest('S')), '"html" or "text"'];
    }

    /**
     * @param \Closure(Client): mixed $call
     */
    #[Test]
    #[DataProvider('invalidCalls')]
    public function invalidCallsAreRejectedBeforeSending(\Closure $call, string $message): void
    {
        try {
            $call($this->client());
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function aSingleSendStillAcceptsCcBccAndAttachments(): void
    {
        $this->mock->json(202, ['success' => true, 'id' => 'msg_1']);

        $this->client()->messages()->send(new SendRequest(
            to: 'a@example.com',
            subject: 'S',
            text: 'T',
            cc: ['c@example.com'],
            bcc: ['b@example.com'],
            attachments: [Attachment::fromContent('a', 'a.txt')],
        ));

        $body = self::jsonBody($this->mock->last());
        self::assertSame(['c@example.com'], $body['cc'] ?? null);
        self::assertSame(['b@example.com'], $body['bcc'] ?? null);
        self::assertCount(1, \is_array($body['attachments'] ?? null) ? $body['attachments'] : []);
    }

    #[Test]
    public function aRemovalNoteOfTenCharactersIsAccepted(): void
    {
        $this->mock->json(201, ['data' => ['id' => 1, 'status' => 'pending']]);

        // Ten characters, counted as characters (not bytes).
        $this->client()->suppressions()->requestRemoval('a@example.com', 'Şikâyetçiğ');

        self::assertSame(['email' => 'a@example.com', 'note' => 'Şikâyetçiğ'], self::jsonBody($this->mock->last()));
    }
}
