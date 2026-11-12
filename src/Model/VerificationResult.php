<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * The result of verifying one address (the `VerificationResult` schema). $result
 * is one of the SenderTR\Enum\VerificationStatus values.
 */
final readonly class VerificationResult
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $email = null,
        public ?string $result = null,
        public ?int $score = null,
        public ?bool $mxFound = null,
        public ?bool $smtpCheck = null,
        public ?string $smtpMessage = null,
        public ?bool $isDisposable = null,
        public ?bool $isRoleBased = null,
        public ?bool $isCatchAll = null,
        public ?bool $isSpamTrap = null,
        public ?string $requestId = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            email: Data::string($data, 'email'),
            result: Data::string($data, 'result'),
            score: Data::int($data, 'score'),
            mxFound: Data::bool($data, 'mx_found'),
            smtpCheck: Data::bool($data, 'smtp_check'),
            smtpMessage: Data::string($data, 'smtp_message'),
            isDisposable: Data::bool($data, 'is_disposable'),
            isRoleBased: Data::bool($data, 'is_role_based'),
            isCatchAll: Data::bool($data, 'is_catch_all'),
            isSpamTrap: Data::bool($data, 'is_spam_trap'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
        );
    }
}
