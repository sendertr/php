<?php

declare(strict_types=1);

namespace SenderTR\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\MultipleRecipientsNotSupportedException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Message\Message;
use SenderTR\Message\SendRequest;
use SenderTR\Profile;
use SenderTR\ProfileDefaults;
use SenderTR\RetryConfig;
use SenderTR\Tests\Support\SdkTestCase;

final class PaginationAndChunkingTest extends SdkTestCase
{
    /**
     * @param list<string> $ids
     */
    private function queuePage(array $ids, int $current, int $last): void
    {
        $this->mock->json(200, [
            'data' => array_map(static fn(string $id): array => ['id' => $id, 'status' => 'sent'], $ids),
            'meta' => ['current_page' => $current, 'per_page' => 2, 'total' => 5, 'last_page' => $last],
        ]);
    }

    #[Test]
    public function pagesAreFetchedLazilyDuringIteration(): void
    {
        $this->queuePage(['m1', 'm2'], 1, 3);
        $this->queuePage(['m3', 'm4'], 2, 3);
        $this->queuePage(['m5'], 3, 3);

        $page = $this->client()->messages()->list(perPage: 2);
        self::assertSame(1, $this->mock->count());
        self::assertTrue($page->hasNextPage());

        $seen = [];
        foreach ($page as $index => $message) {
            self::assertInstanceOf(Message::class, $message);
            $seen[$index] = $message->id;

            // The next page is requested only when iteration reaches it.
            $expectedRequests = match (true) {
                $index < 2 => 1,
                $index < 4 => 2,
                default => 3,
            };
            self::assertSame($expectedRequests, $this->mock->count());
        }

        self::assertSame(['m1', 'm2', 'm3', 'm4', 'm5'], $seen);
        $requests = $this->mock->requests();
        self::assertSame(self::BASE . '/messages?per_page=2', (string) $requests[0]->getUri());
        self::assertSame(self::BASE . '/messages?per_page=2&page=2', (string) $requests[1]->getUri());
        self::assertSame(self::BASE . '/messages?per_page=2&page=3', (string) $requests[2]->getUri());
    }

    #[Test]
    public function breakingOutOfTheLoopStopsFetching(): void
    {
        $this->queuePage(['m1', 'm2'], 1, 3);
        $this->queuePage(['m3', 'm4'], 2, 3);

        foreach ($this->client()->messages()->list() as $message) {
            if ($message->id === 'm1') {
                break;
            }
        }

        self::assertSame(1, $this->mock->count());
    }

    #[Test]
    public function nextPageAndAll(): void
    {
        $this->queuePage(['m1', 'm2'], 1, 2);
        $this->queuePage(['m3'], 2, 2);
        $this->queuePage(['m1', 'm2'], 1, 2);
        $this->queuePage(['m3'], 2, 2);

        $client = $this->client();
        $first = $client->messages()->list();
        $second = $first->nextPage();
        self::assertNotNull($second);
        self::assertSame(['m3'], array_map(static fn(Message $m): ?string => $m->id, $second->items()));
        self::assertFalse($second->hasNextPage());
        self::assertNull($second->nextPage());

        $all = $client->messages()->list()->all();
        self::assertSame(['m1', 'm2', 'm3'], array_map(static fn(Message $m): ?string => $m->id, $all));
    }

    #[Test]
    public function aPayloadWithoutMetaIsASinglePage(): void
    {
        $this->mock->json(200, ['data' => [['id' => 1]]]);

        $page = $this->client()->webhooks()->list();

        self::assertNull($page->meta());
        self::assertFalse($page->hasNextPage());
        self::assertSame([1], array_map(static fn($w): ?int => $w->id, $page->all()));
        self::assertSame(1, $this->mock->count());
    }

    #[Test]
    public function genericListsPaginateWithThePageParameterToo(): void
    {
        $this->mock->json(200, ['data' => [['id' => 1]], 'meta' => ['current_page' => 1, 'last_page' => 2]]);
        $this->mock->json(200, ['data' => [['id' => 2]], 'meta' => ['current_page' => 2, 'last_page' => 2]]);

        self::assertSame([1, 2], array_map(static fn($c): ?int => $c->id, $this->client()->contacts()->list()->all()));
        self::assertSame(self::BASE . '/contacts?page=2', (string) $this->mock->last()->getUri());
    }

    #[Test]
    public function nonObjectListItemsAreReported(): void
    {
        $this->mock->json(200, ['data' => ['a', 'b']]);

        $this->expectException(SenderTRException::class);
        $this->client()->segments()->list();
    }

    #[Test]
    public function perPageAbove100IsRejectedBeforeSending(): void
    {
        try {
            $this->client()->messages()->list(perPage: 101);
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function invalidDatesAreRejectedBeforeSending(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->client()->messages()->list(from: '09.11.2026');
        } finally {
            self::assertSame(0, $this->mock->count());
        }
    }

    #[Test]
    public function batchesAbove500MessagesAreRejectedBeforeSending(): void
    {
        $messages = array_fill(0, 501, new SendRequest(to: 'a@example.com', subject: 'S'));

        try {
            $this->client()->messages()->sendBatch($messages);
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function aBatchOfExactly500IsSent(): void
    {
        $this->mock->json(200, ['accepted' => 500]);

        $this->client()->messages()->sendBatch(array_fill(0, 500, new SendRequest(to: 'a@example.com', subject: 'S')));

        $body = self::jsonBody($this->mock->last());
        self::assertIsArray($body);
        self::assertIsArray($body['messages']);
        self::assertCount(500, $body['messages']);
        self::assertArrayNotHasKey('defaults', $body);
    }

    #[Test]
    public function anEmptyBatchIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->messages()->sendBatch([]);
    }

    /**
     * @return list<string>
     */
    private static function recipients(int $count): array
    {
        return array_map(static fn(int $i): string => \sprintf('user%d@example.com', $i), range(1, $count));
    }

    /**
     * @param list<string> $recipients
     *
     * @return list<array<string, mixed>>
     */
    private static function expectedMessages(array $recipients): array
    {
        return array_map(static fn(string $to): array => ['to' => $to, 'subject' => 'Duyuru', 'html' => '<p>Merhaba</p>'], $recipients);
    }

    #[Test]
    public function sendToEachChunksBy500WithOneDerivedKeyPerChunk(): void
    {
        $this->mock->json(200, ['accepted' => 500, 'rejected' => 0, 'results' => []]);
        $this->mock->json(200, ['accepted' => 499, 'rejected' => 1, 'results' => []]);
        $this->mock->json(200, ['accepted' => 1, 'rejected' => 0, 'results' => []]);
        $recipients = self::recipients(1001);

        $results = $this->client()->messages()->sendToEach(
            new SendRequest(to: 'ignored@example.com', subject: 'Duyuru', html: '<p>Merhaba</p>'),
            $recipients,
            'campaign-42',
        );

        self::assertCount(3, $results);
        self::assertSame(1, $results[2]->accepted);
        self::assertSame(1, $results[1]->rejected);
        $requests = $this->mock->requests();
        self::assertCount(3, $requests);

        self::assertRequest($requests[0], 'POST', '/send/batch', ['messages' => self::expectedMessages(\array_slice($recipients, 0, 500))], 'campaign-42-0');
        self::assertRequest($requests[1], 'POST', '/send/batch', ['messages' => self::expectedMessages(\array_slice($recipients, 500, 500))], 'campaign-42-1');
        self::assertRequest($requests[2], 'POST', '/send/batch', ['messages' => self::expectedMessages(\array_slice($recipients, 1000))], 'campaign-42-2');
    }

    #[Test]
    public function sendToEachWithOneChunkUsesTheKeyUnchanged(): void
    {
        $this->mock->json(200, ['data' => []]);

        $this->client()->messages()->sendToEach(new SendRequest(subject: 'Duyuru', html: '<p>Merhaba</p>'), self::recipients(3), 'k');

        self::assertRequest($this->mock->last(), 'POST', '/send/batch', ['messages' => self::expectedMessages(self::recipients(3))], 'k');
    }

    #[Test]
    public function sendToEachWithoutKeyOrRetriesSendsNoKey(): void
    {
        $this->mock->json(200, ['data' => []]);
        $this->mock->json(200, ['data' => []]);

        $this->client()->messages()->sendToEach(new SendRequest(subject: 'S'), self::recipients(501));

        foreach ($this->mock->requests() as $request) {
            self::assertFalse($request->hasHeader('Idempotency-Key'));
        }
    }

    #[Test]
    public function sendToEachDerivesKeysFromAGeneratedKeyWhenRetriesAreEnabled(): void
    {
        $this->mock->json(500, ['error' => 'server_error', 'message' => 'x']);
        $this->mock->json(200, ['data' => []]);
        $this->mock->json(200, ['data' => []]);

        $this->client($this->profile(maxAttempts: 2))->messages()->sendToEach(new SendRequest(subject: 'S'), self::recipients(501));

        $keys = array_map(static fn($r): string => $r->getHeaderLine('Idempotency-Key'), $this->mock->requests());
        self::assertCount(3, $keys);
        self::assertStringEndsWith('-0', $keys[0]);
        self::assertSame($keys[0], $keys[1], 'A chunk keeps its key across retries.');
        self::assertStringEndsWith('-1', $keys[2]);
        self::assertSame(substr($keys[0], 0, -2), substr($keys[2], 0, -2));
    }

    #[Test]
    public function aDerivedKeyLongerThan128CharactersIsRejectedBeforeSending(): void
    {
        try {
            $this->client()->messages()->sendToEach(new SendRequest(subject: 'S'), self::recipients(501), str_repeat('k', 127));
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function sendToEachRejectsCcAndBccBeforeSending(): void
    {
        try {
            $this->client()->messages()->sendToEach(new SendRequest(subject: 'S', cc: ['cc@example.com'], bcc: ['audit@example.com']), ['a@example.com', 'b@example.com']);
            self::fail('InvalidArgumentException expected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('sets cc, bcc', $e->getMessage());
        }

        self::assertSame(0, $this->mock->count());
    }

    #[Test]
    public function aSplitSendWithCcIsRejectedButASingleRecipientSendKeepsIt(): void
    {
        $this->mock->json(202, ['success' => true, 'id' => 'msg_1']);
        $base = new SendRequest(subject: 'S', cc: ['cc@example.com']);

        $outcome = $this->client($this->profile(split: true))->messages()->sendToRecipients($base, ['a@example.com']);
        self::assertFalse($outcome->isSplit());
        self::assertSame(['cc@example.com'], self::jsonBody($this->mock->last())['cc'] ?? null);

        $this->expectException(InvalidArgumentException::class);
        $this->client($this->profile(split: true))->messages()->sendToRecipients($base, ['a@example.com', 'b@example.com']);
    }

    #[Test]
    public function sendToEachAppliesProfileDefaultsToEveryMessage(): void
    {
        $this->mock->json(200, ['data' => []]);
        $profile = new Profile('default', self::API_KEY, defaults: new ProfileDefaults(fromEmail: 'noreply@example.com', tags: ['bulk']));

        $this->client($profile)->messages()->sendToEach(new SendRequest(subject: 'S'), ['a@example.com']);

        self::assertSame(
            ['messages' => [['to' => 'a@example.com', 'subject' => 'S', 'from_email' => 'noreply@example.com', 'tags' => ['bulk']]]],
            self::jsonBody($this->mock->last()),
        );
    }

    #[Test]
    public function sendToEachNeedsRecipients(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->messages()->sendToEach(new SendRequest(subject: 'S'), []);
    }

    #[Test]
    public function oneRecipientIsSentWithSend(): void
    {
        $this->mock->json(202, ['id' => 'msg_1']);

        $outcome = $this->client()->messages()->sendToRecipients(new SendRequest(subject: 'S'), ['a@example.com'], 'k');

        self::assertFalse($outcome->isSplit());
        self::assertSame('msg_1', $outcome->response?->id);
        self::assertSame([], $outcome->batches);
        self::assertRequest($this->mock->last(), 'POST', '/send', ['to' => 'a@example.com', 'subject' => 'S'], 'k');
    }

    #[Test]
    public function severalRecipientsWithSplitRecipientsAreSentWithSendToEach(): void
    {
        $this->mock->json(200, ['accepted' => 2]);

        $outcome = $this->client($this->profile(split: true))->messages()->sendToRecipients(new SendRequest(subject: 'S'), ['a@example.com', 'b@example.com']);

        self::assertTrue($outcome->isSplit());
        self::assertNull($outcome->response);
        self::assertCount(1, $outcome->batches);
        self::assertRequest($this->mock->last(), 'POST', '/send/batch', [
            'messages' => [['to' => 'a@example.com', 'subject' => 'S'], ['to' => 'b@example.com', 'subject' => 'S']],
        ]);
    }

    #[Test]
    public function severalRecipientsWithoutSplitRecipientsThrow(): void
    {
        try {
            $this->client(new Profile('marketing', self::API_KEY, retry: new RetryConfig()))
                ->messages()->sendToRecipients(new SendRequest(subject: 'S'), ['a@example.com', 'b@example.com', 'c@example.com']);
            self::fail('MultipleRecipientsNotSupportedException expected.');
        } catch (MultipleRecipientsNotSupportedException $e) {
            self::assertSame(3, $e->recipientCount);
            self::assertSame('marketing', $e->profileName);
            self::assertNull($e->httpStatus);
            self::assertStringContainsString('split_recipients', $e->getMessage());
        }

        self::assertSame(0, $this->mock->count());
    }
}
