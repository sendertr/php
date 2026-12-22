<?php

declare(strict_types=1);

namespace SenderTR;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use SenderTR\Http\Sleeper;
use SenderTR\Http\SystemSleeper;
use SenderTR\Internal\Data;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\ContentCheckRequest;
use SenderTR\Model\ContentCheckResult;
use SenderTR\Model\VerificationResult;
use SenderTR\Resource\Account;
use SenderTR\Resource\Campaigns;
use SenderTR\Resource\Contacts;
use SenderTR\Resource\Domains;
use SenderTR\Resource\Ecommerce;
use SenderTR\Resource\Lists;
use SenderTR\Resource\Messages;
use SenderTR\Resource\Recipients;
use SenderTR\Resource\Segments;
use SenderTR\Resource\Suppressions;
use SenderTR\Resource\Templates;
use SenderTR\Resource\Webhooks;
use SenderTR\Response\Warning;

/**
 * An immutable API client bound to one profile, with no global state.
 *
 * Obtain clients from a ClientRegistry, or construct one directly with any
 * PSR-18 client and PSR-17 factories.
 */
final class Client
{
    public const string VERSION = '0.3.0';
    /** The OpenAPI spec version (info.version) this SDK version implements. */
    public const string API_SPEC_VERSION = '1.11.0';
    public const int VERIFY_BULK_LIMIT = 100;

    private const array CONTENT_CHECK_FIELDS = ['subject', 'html', 'text', 'from_email', 'from_name', 'reply_to', 'to'];

    private readonly Transport $transport;
    private readonly Messages $messages;
    private readonly Templates $templates;
    private readonly Account $account;
    private readonly Webhooks $webhooks;
    private readonly Contacts $contacts;
    private readonly Lists $lists;
    private readonly Segments $segments;
    private readonly Campaigns $campaigns;
    private readonly Suppressions $suppressions;
    private readonly Recipients $recipients;
    private readonly Ecommerce $ecommerce;
    private readonly Domains $domains;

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
        $this->suppressions = new Suppressions($this->transport);
        $this->recipients = new Recipients($this->transport);
        $this->ecommerce = new Ecommerce($this->transport);
        $this->domains = new Domains($this->transport);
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

    public function suppressions(): Suppressions
    {
        return $this->suppressions;
    }

    public function recipients(): Recipients
    {
        return $this->recipients;
    }

    public function ecommerce(): Ecommerce
    {
        return $this->ecommerce;
    }

    public function domains(): Domains
    {
        return $this->domains;
    }

    /**
     * POST /verify: verifies one address (ability `verify`, 1 credit). A free
     * verification allowance, if any, is used first. The API may take up to
     * 25 seconds.
     */
    public function verify(string $email): VerificationResult
    {
        $response = $this->transport->send('POST', '/verify', body: ['email' => Validate::nonEmpty($email, 'The e-mail address')]);

        return VerificationResult::fromArray($response->object('POST /verify'), $response->requestId);
    }

    /**
     * POST /verify/bulk: verifies up to 100 addresses (ability `verify`, 1
     * credit per distinct address, all charged up front). There is one result
     * per address, in order; see VerificationResult::$charged and $warnings.
     *
     * The API may take up to 45 seconds, longer than the default profile
     * timeout of 30 seconds: raise the timeout for bulk verification.
     *
     * @param list<string> $emails
     *
     * @return list<VerificationResult>
     */
    public function verifyBulk(array $emails): array
    {
        $emails = Validate::stringList($emails, 'The e-mail addresses');
        Validate::count($emails, 1, self::VERIFY_BULK_LIMIT, 'POST /verify/bulk');

        $response = $this->transport->send('POST', '/verify/bulk', body: ['emails' => $emails]);

        $payload = $response->object('POST /verify/bulk');

        $warnings = [];
        foreach (Warning::listFrom($payload) as $warning) {
            if ($warning->index !== null) {
                $warnings[$warning->index][] = $warning;
            }
        }

        $index = 0;

        return Data::objects(
            $payload,
            'results',
            static function (array $item) use ($response, $warnings, &$index): VerificationResult {
                return VerificationResult::fromArray($item, $response->requestId, $warnings[$index++] ?? []);
            },
        );
    }

    /**
     * POST /check/content: checks a message against the sending rule set
     * (ability `send`). Nothing is sent and no credit is used.
     *
     * @param ContentCheckRequest|array<string, mixed> $content
     */
    public function checkContent(ContentCheckRequest|array $content): ContentCheckResult
    {
        $body = $content instanceof ContentCheckRequest
            ? $content->toArray()
            : Validate::onlyKeys(Validate::map($content, 'The content'), self::CONTENT_CHECK_FIELDS, 'POST /check/content');
        $response = $this->transport->send('POST', '/check/content', body: $body);

        return ContentCheckResult::fromArray($response->object('POST /check/content'), $response->requestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['profile' => $this->profile->__debugInfo()];
    }
}
