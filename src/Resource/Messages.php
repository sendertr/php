<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Enum\MessageStatus;
use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Exception\MultipleRecipientsNotSupportedException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Message\Message;
use SenderTR\Message\SendOutcome;
use SenderTR\Message\SendRequest;
use SenderTR\Message\SendResponse;
use SenderTR\Profile;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Transactional sending and the message log: POST /send, POST /send/batch,
 * GET /messages, GET /messages/{id}, DELETE /messages/{id}.
 */
final class Messages
{
    public const int BATCH_LIMIT = 500;
    public const int PER_PAGE_MAX = 100;

    /**
     * @internal use Client::messages()
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly Profile $profile,
    ) {}

    /**
     * POST /send. Profile defaults fill in unset fields.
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

        if (!\is_array($response->payload)) {
            throw new SenderTRException('The SenderTR API returned an unexpected response for POST /send.', null, $response->status, $response->requestId);
        }

        return SendResponse::fromArray($response->payload, $response->requestId);
    }

    /**
     * POST /send/batch with at most 500 messages.
     *
     * Profile defaults are merged into `defaults` (fields set in $defaults win);
     * fields set on a message win over both.
     *
     * @param list<SendRequest> $messages
     */
    public function sendBatch(array $messages, ?SendRequest $defaults = null, ?string $idempotencyKey = null): Result
    {
        $this->assertBatch($messages);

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
     * chunks of 500. Returns one Result per chunk.
     *
     * Each chunk has its own Idempotency-Key, derived from the given (or, with
     * retries enabled, generated) key: a single chunk uses the key unchanged,
     * several chunks use `<key>-0`, `<key>-1`, ... Repeating the call with the
     * same key therefore never duplicates a chunk that already went out.
     *
     * The base request is copied unchanged, including cc and bcc: those
     * addresses receive one copy per To recipient.
     *
     * @param list<string> $recipients
     *
     * @return list<Result>
     */
    public function sendToEach(SendRequest $base, array $recipients, ?string $idempotencyKey = null): array
    {
        $recipients = $this->assertRecipients($recipients);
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
     *  - one recipient → send();
     *  - more than one, with the profile's split_recipients enabled → sendToEach();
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
     * GET /messages.
     *
     * @param \DateTimeInterface|string|null $from    start date (Y-m-d)
     * @param \DateTimeInterface|string|null $toDate  end date (Y-m-d)
     * @param int|null                       $perPage 1 to 100
     *
     * @return Page<Message>
     */
    public function list(
        MessageStatus|string|null $status = null,
        \DateTimeInterface|string|null $from = null,
        \DateTimeInterface|string|null $toDate = null,
        ?int $perPage = null,
    ): Page {
        if ($perPage !== null && ($perPage < 1 || $perPage > self::PER_PAGE_MAX)) {
            throw new InvalidArgumentException(\sprintf('per_page must be between 1 and %d, %d given.', self::PER_PAGE_MAX, $perPage));
        }

        $query = array_filter([
            'status' => $status instanceof MessageStatus ? $status->value : $status,
            'from' => self::date($from, 'from'),
            'to_date' => self::date($toDate, 'to_date'),
            'per_page' => $perPage,
        ], static fn(mixed $value): bool => $value !== null && $value !== '');

        return Paginator::fetch($this->transport, '/messages', $query, Message::fromArray(...));
    }

    /**
     * GET /messages/{id}, by msg_… id or Message-ID.
     */
    public function get(string $id): Message
    {
        $response = $this->transport->get('/messages/' . rawurlencode(Validate::nonEmpty($id, 'The message id')));

        if (!\is_array($response->payload)) {
            throw new SenderTRException('The SenderTR API returned an unexpected response for GET /messages/{id}.', null, $response->status, $response->requestId);
        }

        return Message::fromArray($response->payload);
    }

    /**
     * DELETE /messages/{id}: cancels a queued message.
     */
    public function cancel(string $id): Result
    {
        $response = $this->transport->send('DELETE', '/messages/' . rawurlencode(Validate::nonEmpty($id, 'The message id')));

        return new Result($response->payload, $response->status, $response->requestId);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function postBatch(array $body, ?string $idempotencyKey): Result
    {
        $response = $this->transport->send('POST', '/send/batch', body: $body, idempotencyKey: $idempotencyKey);

        return new Result($response->payload, $response->status, $response->requestId);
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

    private static function date(\DateTimeInterface|string|null $value, string $name): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ($value !== null && $value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException(\sprintf('%s must be a date in Y-m-d format, "%s" given.', $name, $value));
        }

        return $value;
    }
}
