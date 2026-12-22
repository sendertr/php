<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\MessageStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\MultipleRecipientsNotSupportedException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Message\BatchResponse;
use SenderTR\Message\Message;
use SenderTR\Message\MessageCancellation;
use SenderTR\Message\SendOutcome;
use SenderTR\Message\SendRequest;
use SenderTR\Message\SendResponse;
use SenderTR\Model\Stats;
use SenderTR\Profile;
use SenderTR\Response\Page;

/**
 * Transactional sending and the message log: POST /send, POST /send/batch,
 * GET /messages, GET /messages/{id}, DELETE /messages/{id}, GET /stats.
 */
final class Messages
{
    public const int BATCH_LIMIT = 500;
    public const int PER_PAGE_MAX = 100;
    public const int STATS_DAYS_MAX = 90;

    /**
     * @internal use Client::messages()
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly Profile $profile,
    ) {}

    /**
     * POST /send. Profile defaults fill in unset fields. Check
     * SendResponse::$warnings and SendResponse::failedRecipients().
     *
     * When the message cannot be queued the API answers 503
     * `queue_unavailable` (ServerException): nothing was sent.
     *
     * When retries are enabled and no key is given, an Idempotency-Key is
     * generated and reused across the retries of this call.
     */
    public function send(SendRequest $request, ?string $idempotencyKey = null): SendResponse
    {
        $key = $this->transport->idempotencyKeyFor($idempotencyKey);
        $response = $this->transport->send(
            'POST',
            '/send',
            body: $request->withProfileDefaults($this->profile)->toArray(),
            idempotencyKey: $key,
        );

        return SendResponse::fromArray($response->object('POST /send'), $response->requestId, $response->replayed);
    }

    /**
     * POST /send/batch with at most 500 messages. Each message is evaluated on
     * its own: check BatchResponse::$rejected and the per-message results.
     *
     * Profile defaults are merged into `defaults` (fields set in $defaults win);
     * fields set on a message win over both. Batch messages (the spec's
     * `BatchMessage`) cannot carry cc, bcc or attachments; send those with send().
     *
     * @param list<SendRequest> $messages
     */
    public function sendBatch(array $messages, ?SendRequest $defaults = null, ?string $idempotencyKey = null): BatchResponse
    {
        $this->assertBatch($messages);
        self::assertBatchMessage($defaults, 'The batch defaults');
        foreach ($messages as $index => $message) {
            self::assertBatchMessage($message, \sprintf('Batch message %d', $index));
        }

        $body = [];
        $batchDefaults = ($defaults ?? new SendRequest())->withProfileDefaults($this->profile);
        if (!$batchDefaults->isEmpty()) {
            $body['defaults'] = $batchDefaults->toArray();
        }
        $body['messages'] = array_map(static fn(SendRequest $message): array => $message->toArray(), $messages);

        return $this->postBatch($body, $this->transport->idempotencyKeyFor($idempotencyKey));
    }

    /**
     * Sends one copy of $base to each recipient through POST /send/batch, in
     * chunks of 500. Returns one BatchResponse per chunk.
     *
     * Each chunk has its own Idempotency-Key, derived from the given (or, with
     * retries enabled, generated) key: a single chunk uses the key unchanged,
     * several chunks use `<key>-0`, `<key>-1`, ... Repeating the call with the
     * same key therefore never duplicates a chunk that already went out.
     *
     * The base request is copied for each recipient. It cannot carry cc, bcc
     * or attachments, which POST /send/batch does not support: an
     * InvalidArgumentException is thrown before anything is sent.
     *
     * @param list<string> $recipients
     *
     * @return list<BatchResponse>
     */
    public function sendToEach(SendRequest $base, array $recipients, ?string $idempotencyKey = null): array
    {
        $recipients = $this->assertRecipients($recipients);
        self::assertBatchMessage($base, 'sendToEach()');
        $chunks = array_chunk($recipients, self::BATCH_LIMIT);
        $baseKey = $this->transport->idempotencyKeyFor($idempotencyKey);

        $keys = [];
        foreach (array_keys($chunks) as $index) {
            $keys[$index] = $baseKey === null || \count($chunks) === 1
                ? $baseKey
                : Validate::idempotencyKey($baseKey . '-' . $index);
        }

        $base = $base->withProfileDefaults($this->profile);
        $results = [];
        foreach ($chunks as $index => $chunk) {
            $body = [
                'messages' => array_map(static fn(string $to): array => $base->withTo($to)->toArray(), $chunk),
            ];
            $results[] = $this->postBatch($body, $keys[$index]);
        }

        return $results;
    }

    /**
     * The multiple-recipient rule, shared by every framework package:
     *
     *  - one recipient → send() (cc, bcc and attachments allowed);
     *  - more than one, with the profile's split_recipients enabled → sendToEach()
     *    (no cc, bcc or attachments);
     *  - more than one without it → MultipleRecipientsNotSupportedException.
     *
     * @param list<string> $recipients the To recipients; $base->to is ignored
     *
     * @throws MultipleRecipientsNotSupportedException
     */
    public function sendToRecipients(SendRequest $base, array $recipients, ?string $idempotencyKey = null): SendOutcome
    {
        $recipients = $this->assertRecipients($recipients);

        if (\count($recipients) === 1) {
            return SendOutcome::single($this->send($base->withTo($recipients[0]), $idempotencyKey));
        }

        if (!$this->profile->splitRecipients) {
            throw new MultipleRecipientsNotSupportedException(\count($recipients), $this->profile->name);
        }

        return SendOutcome::split($this->sendToEach($base, $recipients, $idempotencyKey));
    }

    /**
     * GET /messages, newest first, limited to the plan's retention window
     * (`meta.retention_months`, in Page::result()). Reading needs
     * `messages:read`, which `send` also grants.
     *
     * The $to, $tag and $subject searches cover the last 30 days
     * (`meta.search_days`); Page::warnings() tells what was narrowed or
     * ignored.
     *
     * @param \DateTimeInterface|string|null $from    start date (Y-m-d)
     * @param \DateTimeInterface|string|null $toDate  end date (Y-m-d)
     * @param int|null                       $perPage 1 to 100 (API default 25)
     * @param int|null                       $page    the first page to fetch (default 1)
     * @param string|null                    $to      recipient address (exact match; for the end date use $toDate)
     * @param string|null                    $tag     messages that have this tag
     * @param string|null                    $subject text contained in the subject
     *
     * @return Page<Message>
     */
    public function list(
        MessageStatus|string|null $status = null,
        \DateTimeInterface|string|null $from = null,
        \DateTimeInterface|string|null $toDate = null,
        ?int $perPage = null,
        ?int $page = null,
        ?string $to = null,
        ?string $tag = null,
        ?string $subject = null,
    ): Page {
        $query = Validate::withoutNulls([
            'status' => $status instanceof MessageStatus ? $status->value : ($status === '' ? null : $status),
            'from' => Validate::date($from, 'from'),
            'to_date' => Validate::date($toDate, 'to_date'),
            'to' => $to === '' ? null : $to,
            'tag' => $tag === '' ? null : $tag,
            'subject' => $subject === '' ? null : $subject,
            'per_page' => Validate::perPage($perPage, self::PER_PAGE_MAX),
        ]);

        return Paginator::fetch($this->transport, '/messages', $query, static fn(array $item): Message => Message::fromArray($item), Validate::page($page));
    }

    /**
     * GET /stats: transactional counts and rates of the last $days days,
     * including today (ability `messages:read`, which `send` also grants).
     *
     * @param int|null $days 1 to 90 (API default 30)
     */
    public function stats(?int $days = null): Stats
    {
        if ($days !== null && ($days < 1 || $days > self::STATS_DAYS_MAX)) {
            throw new InvalidArgumentException(\sprintf('days must be between 1 and %d, %d given.', self::STATS_DAYS_MAX, $days));
        }
        $response = $this->transport->get('/stats', $days === null ? [] : ['days' => $days]);

        return Stats::fromArray($response->data('GET /stats'), $response->requestId);
    }

    /**
     * GET /messages/{id}, by msg_… id or Message-ID.
     */
    public function get(string $id): Message
    {
        $response = $this->transport->get('/messages/' . rawurlencode(Validate::nonEmpty($id, 'The message id')));

        return Message::fromArray($response->object('GET /messages/{id}'), $response->requestId);
    }

    /**
     * DELETE /messages/{id}: cancels a queued message. A message that can no
     * longer be cancelled is answered with 409 `not_cancellable` (ConflictException).
     */
    public function cancel(string $id): MessageCancellation
    {
        $response = $this->transport->send('DELETE', '/messages/' . rawurlencode(Validate::nonEmpty($id, 'The message id')));

        return MessageCancellation::fromArray($response->object('DELETE /messages/{id}'), $response->requestId);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function postBatch(array $body, ?string $idempotencyKey): BatchResponse
    {
        $response = $this->transport->send('POST', '/send/batch', body: $body, idempotencyKey: $idempotencyKey);

        return BatchResponse::fromArray($response->object('POST /send/batch'), $response->requestId, $response->replayed);
    }

    /**
     * The spec's `BatchMessage` has no cc, bcc or attachments, and the API
     * rejects the whole batch when one message carries them.
     */
    private static function assertBatchMessage(?SendRequest $message, string $what): void
    {
        if ($message === null) {
            return;
        }

        $unsupported = array_keys(array_filter([
            'cc' => $message->cc,
            'bcc' => $message->bcc,
            'attachments' => $message->attachments,
        ], static fn(?array $value): bool => $value !== null && $value !== []));

        if ($unsupported !== []) {
            throw new InvalidArgumentException(\sprintf(
                '%s sets %s, which POST /send/batch does not support. Send messages with cc, bcc or attachments one by one with send().',
                $what,
                implode(', ', $unsupported),
            ));
        }
    }

    /**
     * @param array<mixed> $messages
     */
    private function assertBatch(array $messages): void
    {
        if ($messages === []) {
            throw new InvalidArgumentException('sendBatch() needs at least one message.');
        }
        if (\count($messages) > self::BATCH_LIMIT) {
            throw new InvalidArgumentException(\sprintf(
                'sendBatch() accepts at most %d messages, %d given. Use sendToEach() or split the batch.',
                self::BATCH_LIMIT,
                \count($messages),
            ));
        }
        if (!array_is_list($messages)) {
            throw new InvalidArgumentException('sendBatch() expects a list of SenderTR\Message\SendRequest.');
        }
        foreach ($messages as $message) {
            if (!$message instanceof SendRequest) {
                throw new InvalidArgumentException('sendBatch() expects a list of SenderTR\Message\SendRequest.');
            }
        }
    }

    /**
     * @param array<mixed> $recipients
     *
     * @return non-empty-list<string>
     */
    private function assertRecipients(array $recipients): array
    {
        $list = [];
        foreach ($recipients as $recipient) {
            if (!\is_string($recipient) || trim($recipient) === '') {
                throw new InvalidArgumentException('Recipients must be non-empty e-mail address strings.');
            }
            $list[] = $recipient;
        }

        if ($list === []) {
            throw new InvalidArgumentException('At least one recipient is required.');
        }

        return $list;
    }
}
