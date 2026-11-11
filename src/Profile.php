<?php

declare(strict_types=1);

namespace SenderTR;

use SenderTR\Exception\InvalidArgumentException;

/**
 * A profile is one SenderTR API key plus its settings.
 *
 * Profile names are shared by sendertr/php and every framework package built on
 * it; the core attaches no package-specific meaning to a name. Name profiles
 * after the sending-account names users see in the SenderTR panel.
 *
 * The API key and webhook secret are redacted from var_dump(), print_r() and
 * json_encode() output.
 */
final readonly class Profile implements \JsonSerializable
{
    public const string DEFAULT_NAME = 'default';
    public const string DEFAULT_BASE_URL = 'https://api.sendertr.com/v1';
    public const float DEFAULT_TIMEOUT = 30.0;
    public const string REDACTED = '[redacted]';

    public string $name;
    public string $apiKey;
    public string $baseUrl;
    public float $timeout;
    public RetryConfig $retry;
    public ProfileDefaults $defaults;
    public bool $splitRecipients;
    /** The webhook signing secret, used by SenderTR\Webhook\WebhookSignature::fromProfile(). */
    public ?string $webhookSecret;

    /**
     * @param float $timeout request timeout in seconds
     */
    public function __construct(
        string $name,
        #[\SensitiveParameter]
        string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT,
        ?RetryConfig $retry = null,
        ?ProfileDefaults $defaults = null,
        bool $splitRecipients = false,
        #[\SensitiveParameter]
        ?string $webhookSecret = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('The profile name must not be empty.');
        }
        if (trim($apiKey) === '') {
            throw new InvalidArgumentException(\sprintf('The API key of SenderTR profile "%s" must not be empty.', $name));
        }
        if (preg_match('#^https?://[^/\s]+(/\S*)?$#i', $baseUrl) !== 1) {
            throw new InvalidArgumentException(\sprintf('The base_url of SenderTR profile "%s" must be an absolute http(s) URL.', $name));
        }
        if ($timeout <= 0) {
            throw new InvalidArgumentException(\sprintf('The timeout of SenderTR profile "%s" must be greater than zero.', $name));
        }

        $this->name = $name;
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
        $this->retry = $retry ?? new RetryConfig();
        $this->defaults = $defaults ?? new ProfileDefaults();
        $this->splitRecipients = $splitRecipients;
        $this->webhookSecret = $webhookSecret === '' ? null : $webhookSecret;
    }

    /**
     * Builds a profile from the snake_case configuration keys shared by every
     * framework package:
     *
     *  - `api_key` (required)
     *  - `base_url`, `timeout`
     *  - `retry.max_attempts`
     *  - `defaults.*` (see ProfileDefaults::KEYS)
     *  - `split_recipients`
     *  - `webhook_secret`
     *
     * Other top-level keys are ignored, so framework configs can keep their own
     * settings next to these.
     *
     * @param array<mixed> $config
     */
    public static function fromArray(string $name, #[\SensitiveParameter] array $config): self
    {
        $apiKey = $config['api_key'] ?? null;
        if (!\is_string($apiKey) || trim($apiKey) === '') {
            throw new InvalidArgumentException(\sprintf('SenderTR profile "%s" has no api_key.', $name));
        }

        $baseUrl = $config['base_url'] ?? null;
        if ($baseUrl === null || $baseUrl === '') {
            $baseUrl = self::DEFAULT_BASE_URL;
        }
        if (!\is_string($baseUrl)) {
            throw new InvalidArgumentException(\sprintf('The base_url of SenderTR profile "%s" must be a string.', $name));
        }

        $timeout = $config['timeout'] ?? null;
        if ($timeout === null || $timeout === '') {
            $timeout = self::DEFAULT_TIMEOUT;
        }
        if (\is_string($timeout) && is_numeric($timeout)) {
            $timeout = (float) $timeout;
        }
        if (!\is_int($timeout) && !\is_float($timeout)) {
            throw new InvalidArgumentException(\sprintf('The timeout of SenderTR profile "%s" must be a number of seconds.', $name));
        }

        $retry = $config['retry'] ?? [];
        if (!\is_array($retry)) {
            throw new InvalidArgumentException(\sprintf('The retry setting of SenderTR profile "%s" must be an array.', $name));
        }

        $defaults = $config['defaults'] ?? [];
        if (!\is_array($defaults)) {
            throw new InvalidArgumentException(\sprintf('The defaults of SenderTR profile "%s" must be an array.', $name));
        }

        $split = $config['split_recipients'] ?? false;
        if (!\is_bool($split)) {
            throw new InvalidArgumentException(\sprintf('The split_recipients setting of SenderTR profile "%s" must be a boolean.', $name));
        }

        $webhookSecret = $config['webhook_secret'] ?? null;
        if ($webhookSecret !== null && !\is_string($webhookSecret)) {
            throw new InvalidArgumentException(\sprintf('The webhook_secret of SenderTR profile "%s" must be a string.', $name));
        }

        return new self(
            name: $name,
            apiKey: $apiKey,
            baseUrl: $baseUrl,
            timeout: (float) $timeout,
            retry: RetryConfig::fromArray($retry),
            defaults: ProfileDefaults::fromArray($defaults),
            splitRecipients: $split,
            webhookSecret: $webhookSecret,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->redacted();
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return $this->redacted();
    }

    /**
     * @return array<string, mixed>
     */
    private function redacted(): array
    {
        return [
            'name' => $this->name,
            'apiKey' => self::REDACTED,
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'retry' => ['maxAttempts' => $this->retry->maxAttempts],
            'defaults' => $this->defaults->toArray(),
            'splitRecipients' => $this->splitRecipients,
            'webhookSecret' => $this->webhookSecret === null ? null : self::REDACTED,
        ];
    }
}
