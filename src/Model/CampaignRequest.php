<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Enum\MessageType;
use SenderTR\Internal\Validate;

/**
 * Request body of POST /campaigns (the `CampaignCreate` schema). The campaign
 * is created as a draft. Its message type is `marketing` or `transactional`,
 * it targets at most one list or one segment, and a template_id wins over
 * html_content.
 */
final readonly class CampaignRequest
{
    /** @var list<int>|null */
    public ?array $listIds;
    /** @var list<int>|null */
    public ?array $segmentIds;

    /**
     * @param list<int>|null $listIds
     * @param list<int>|null $segmentIds
     * @param string|null    $previewText shown next to the subject in the inbox
     * @param int|null       $templateId  a template of the panel
     */
    public function __construct(
        public string $name,
        public string $subject,
        public string $fromEmail,
        public string $fromName,
        public ?string $replyTo = null,
        public ?string $htmlContent = null,
        public ?MessageType $messageType = null,
        public ?int $sendingDomainId = null,
        ?array $listIds = null,
        ?array $segmentIds = null,
        public ?string $previewText = null,
        public ?int $templateId = null,
    ) {
        Validate::nonEmpty($name, 'The campaign name');
        Validate::nonEmpty($subject, 'The campaign subject');
        Validate::nonEmpty($fromEmail, 'The campaign from_email');
        Validate::nonEmpty($fromName, 'The campaign from_name');
        $this->listIds = $listIds === null ? null : Validate::intList($listIds, 'list_ids');
        $this->segmentIds = $segmentIds === null ? null : Validate::intList($segmentIds, 'segment_ids');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Validate::withoutNulls([
            'name' => $this->name,
            'subject' => $this->subject,
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'reply_to' => $this->replyTo,
            'html_content' => $this->htmlContent,
            'message_type' => $this->messageType?->value,
            'sending_domain_id' => $this->sendingDomainId,
            'list_ids' => $this->listIds,
            'segment_ids' => $this->segmentIds,
            'preview_text' => $this->previewText,
            'template_id' => $this->templateId,
        ]);
    }
}
