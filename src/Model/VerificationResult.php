<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;
use SenderTR\Response\Warning;

/**
 * The result of verifying one address (the `VerificationResult` and
 * `VerifyBulkItem` schemas). $result is one of the
 * SenderTR\Enum\VerificationStatus values, $code the machine-readable reason
 * (`kod`, for example `kabul`, `ret`, `sure_doldu`; new codes may appear, treat
 * an unknown one like `unknown`). $smtpMessage is free diagnostic text.
 */
final readonly class VerificationResult
{
    /**
     * @param array<string, mixed> $raw      the decoded payload, as the API returned it
     * @param bool|null            $charged  whether a credit (or a free verification) was used for this address
     * @param string|null          $message  only for a syntactically invalid item of POST /verify/bulk
     * @param list<Warning>        $warnings for example a reserved domain, or a repeated address in a bulk call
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
        public ?string $code = null,
        public ?bool $charged = null,
        public ?string $message = null,
        public array $warnings = [],
    ) {}

    /**
     * @param array<mixed>       $data
     * @param list<Warning>|null $warnings the warnings of a bulk response that belong to this item
     */
    public static function fromArray(array $data, ?string $requestId = null, ?array $warnings = null): self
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
            code: Data::string($data, 'kod'),
            charged: Data::bool($data, 'charged'),
            message: Data::string($data, 'message'),
            warnings: $warnings ?? Warning::listFrom($data),
        );
    }
}
