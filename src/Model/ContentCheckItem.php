<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * One rule result of a content check (`ContentCheckResult.checks[]`).
 */
final readonly class ContentCheckItem
{
    /**
     * @param array<string, mixed> $raw the decoded payload, as the API returned it
     */
    public function __construct(
        public ?string $name = null,
        public ?bool $passed = null,
        public ?float $scoreImpact = null,
        public ?string $message = null,
        public ?string $suggestion = null,
        public array $raw = [],
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: Data::string($data, 'name'),
            passed: Data::bool($data, 'passed'),
            scoreImpact: Data::float($data, 'score_impact'),
            message: Data::string($data, 'message'),
            suggestion: Data::string($data, 'suggestion'),
            raw: Data::stringKeys($data),
        );
    }
}
