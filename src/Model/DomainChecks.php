<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * DNS check results of a sending domain (`Domain.checks`). $dkim, $dmarc and
 * $spf are `pass`, `fail` or `pending`; $returnPath is `verified`, `failed`
 * or `pending`, and null when the account does not require the custom
 * Return-Path CNAME and none is defined.
 */
final readonly class DomainChecks
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $dkim = null,
        public ?string $dmarc = null,
        public ?string $spf = null,
        public ?string $returnPath = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            dkim: Data::string($data, 'dkim'),
            dmarc: Data::string($data, 'dmarc'),
            spf: Data::string($data, 'spf'),
            returnPath: Data::string($data, 'return_path'),
            raw: Data::stringKeys($data),
        );
    }
}
