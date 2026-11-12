<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The response of POST /check/content (the `ContentCheckResult` schema).
 *
 * $security, $senderDomain and $wouldBlock keep the spec's nested objects as
 * arrays (security: score, reasons, flag_at, block_new_account_at,
 * block_established_at; sender_domain: domain, registered_at, is_young;
 * would_block: new_account, established_account, this_account). $filter is the
 * `filtre` object of the recipient-server filter check, or null.
 */
final readonly class ContentCheckResult
{
    /**
     * @param list<ContentCheckItem>    $checks
     * @param list<string>              $warnings
     * @param list<string>              $suggestions
     * @param array<string, mixed>      $security
     * @param array<string, mixed>      $senderDomain
     * @param array<string, mixed>      $wouldBlock
     * @param array<string, mixed>|null $filter
     * @param array<string, mixed>      $raw          the decoded payload, as the API returned it
     */
    public function __construct(
        public ?int $score = null,
        public array $checks = [],
        public array $warnings = [],
        public array $suggestions = [],
        public array $security = [],
        public array $senderDomain = [],
        public array $wouldBlock = [],
        public ?array $filter = null,
        public ?string $note = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            score: Data::int($data, 'score'),
            checks: Data::objects($data, 'checks', ContentCheckItem::fromArray(...)),
            warnings: Data::stringList($data, 'warnings') ?? [],
            suggestions: Data::stringList($data, 'suggestions') ?? [],
            security: Data::map($data, 'security') ?? [],
            senderDomain: Data::map($data, 'sender_domain') ?? [],
            wouldBlock: Data::map($data, 'would_block') ?? [],
            filter: Data::map($data, 'filtre'),
            note: Data::string($data, 'note'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}
