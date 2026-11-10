<?php

declare(strict_types=1);

namespace SenderTR;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use SenderTR\Http\Sleeper;
use SenderTR\Http\SystemSleeper;
use SenderTR\Internal\Transport;
use SenderTR\Resource\Account;
use SenderTR\Resource\Campaigns;
use SenderTR\Resource\Contacts;
use SenderTR\Resource\Lists;
use SenderTR\Resource\Messages;
use SenderTR\Resource\Segments;
use SenderTR\Resource\Templates;
use SenderTR\Resource\Webhooks;
use SenderTR\Response\Result;

/**
 * An immutable API client bound to one profile, with no global state.
 *
 * Obtain clients from a ClientRegistry, or construct one directly with any
 * PSR-18 client and PSR-17 factories.
 */
final class Client
{
    public const string VERSION = '0.1.0';

    private readonly Transport $transport;
    private readonly Messages $messages;
    private readonly Templates $templates;
    private readonly Account $account;
    private readonly Webhooks $webhooks;
    private readonly Contacts $contacts;
    private readonly Lists $lists;
    private readonly Segments $segments;
    private readonly Campaigns $campaigns;

    public function __construct(
        #[\SensitiveParameter]
        private readonly Profile $profile,
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?LoggerInterface $logger = null,
        ?Sleeper $sleeper = null,
    ) {
        $this->transport = new Transport(
            $profile,
            $httpClient,
            $requestFactory,
            $streamFactory,
            $sleeper ?? new SystemSleeper(),
            $logger,
        );
        $this->messages = new Messages($this->transport, $profile);
        $this->templates = new Templates($this->transport);
        $this->account = new Account($this->transport);
        $this->webhooks = new Webhooks($this->transport);
        $this->contacts = new Contacts($this->transport);
        $this->lists = new Lists($this->transport);
        $this->segments = new Segments($this->transport);
        $this->campaigns = new Campaigns($this->transport);
    }

    public function profile(): Profile
    {
        return $this->profile;
    }

    public function messages(): Messages
    {
        return $this->messages;
    }

    public function templates(): Templates
    {
        return $this->templates;
    }

    public function account(): Account
    {
        return $this->account;
    }

    public function webhooks(): Webhooks
    {
        return $this->webhooks;
    }

    public function contacts(): Contacts
    {
        return $this->contacts;
    }

    public function lists(): Lists
    {
        return $this->lists;
    }

    public function segments(): Segments
    {
        return $this->segments;
    }

    public function campaigns(): Campaigns
    {
        return $this->campaigns;
    }

    /**
     * POST /verify: verifies one e-mail address (costs 1 credit).
     */
    public function verify(string $email): Result
    {
        $response = $this->transport->send('POST', '/verify', body: ['email' => $email]);

        return new Result($response->payload, $response->status, $response->requestId);
    }

    /**
     * POST /check/content: content pre-check (spam score, content review). The
     * spec documents no request body; the payload is sent as given.
     *
     * @param array<string, mixed> $payload
     */
    public function checkContent(array $payload): Result
    {
        $response = $this->transport->send('POST', '/check/content', body: $payload);

        return new Result($response->payload, $response->status, $response->requestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['profile' => $this->profile->__debugInfo()];
    }
}
