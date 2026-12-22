<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Internal\Data;

/**
 * A transactional template with its active version and version list (the `Template` schema).
 * Returned by POST /templates, GET/PUT /templates/{key} and POST /templates/{key}/activate/{version}.
 */
final readonly class Template
{
    /**
     * @param list<TemplateVariable> $variables
     * @param list<TemplateVersion>  $versions
     * @param array<string, mixed>   $raw       the decoded payload, as the API returned it
     * @param bool                   $unchanged true when PUT /templates/{key} found the content equal to the active
     *                                          version and created no new one
     */
    public function __construct(
        public ?string $key = null,
        public ?string $name = null,
        public ?int $activeVersion = null,
        public ?string $subject = null,
        public ?string $html = null,
        public ?string $text = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        public array $variables = [],
        public array $versions = [],
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?string $requestId = null,
        public array $raw = [],
        public bool $unchanged = false,
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): self
    {
        return new self(
            key: Data::string($data, 'key'),
            name: Data::string($data, 'name'),
            activeVersion: Data::int($data, 'active_version'),
            subject: Data::string($data, 'subject'),
            html: Data::string($data, 'html'),
            text: Data::string($data, 'text'),
            fromEmail: Data::string($data, 'from_email'),
            fromName: Data::string($data, 'from_name'),
            replyTo: Data::string($data, 'reply_to'),
            variables: Data::objects($data, 'variables', TemplateVariable::fromArray(...)),
            versions: Data::objects($data, 'versions', TemplateVersion::fromArray(...)),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            requestId: $requestId,
            raw: Data::stringKeys($data),
            unchanged: Data::bool($data, 'unchanged') ?? false,
        );
    }
}
