<?php

declare(strict_types=1);

namespace SenderTR\Message;

use SenderTR\Enum\Priority;
use SenderTR\Exception\InvalidArgumentException;

/**
 * Fluent, mutable builder for SendRequest. Every setter returns the builder;
 * build() returns an immutable SendRequest.
 */
final class SendRequestBuilder
{
    private ?string $to = null;
    private ?string $subject = null;
    private ?string $html = null;
    private ?string $text = null;
    private ?string $template = null;
    /** @var array<string, string|int|float|bool|null>|null */
    private ?array $variables = null;
    private ?string $fromEmail = null;
    private ?string $fromName = null;
    private ?string $replyTo = null;
    /** @var list<string>|null */
    private ?array $cc = null;
    /** @var list<string>|null */
    private ?array $bcc = null;
    /** @var list<Attachment>|null */
    private ?array $attachments = null;
    /** @var array<string, string>|null */
    private ?array $headers = null;
    /** @var list<string>|null */
    private ?array $tags = null;
    /** @var array<string, mixed>|null */
    private ?array $metadata = null;
    private ?bool $trackOpens = null;
    private ?bool $trackClicks = null;
    private ?Priority $priority = null;
    private ?int $expiresIn = null;
    private ?\DateTimeImmutable $sendAt = null;

    public static function fromRequest(SendRequest $request): self
    {
        $builder = new self();
        $builder->to = $request->to;
        $builder->subject = $request->subject;
        $builder->html = $request->html;
        $builder->text = $request->text;
        $builder->template = $request->template;
        $builder->variables = $request->variables;
        $builder->fromEmail = $request->fromEmail;
        $builder->fromName = $request->fromName;
        $builder->replyTo = $request->replyTo;
        $builder->cc = $request->cc;
        $builder->bcc = $request->bcc;
        $builder->attachments = $request->attachments;
        $builder->headers = $request->headers;
        $builder->tags = $request->tags;
        $builder->metadata = $request->metadata;
        $builder->trackOpens = $request->trackOpens;
        $builder->trackClicks = $request->trackClicks;
        $builder->priority = $request->priority;
        $builder->expiresIn = $request->expiresIn;
        $builder->sendAt = $request->sendAt;

        return $builder;
    }

    public function to(?string $to): self
    {
        $this->to = $to;

        return $this;
    }

    public function subject(?string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function html(?string $html): self
    {
        $this->html = $html;

        return $this;
    }

    public function text(?string $text): self
    {
        $this->text = $text;

        return $this;
    }

    /**
     * @param array<string, string|int|float|bool|null>|null $variables
     */
    public function template(?string $template, ?array $variables = null): self
    {
        $this->template = $template;
        if ($variables !== null) {
            $this->variables = $variables;
        }

        return $this;
    }

    /**
     * @param array<string, string|int|float|bool|null>|null $variables
     */
    public function variables(?array $variables): self
    {
        $this->variables = $variables;

        return $this;
    }

    public function variable(string $name, string|int|float|bool|null $value): self
    {
        $this->variables ??= [];
        $this->variables[$name] = $value;

        return $this;
    }

    public function from(?string $email, ?string $name = null): self
    {
        $this->fromEmail = $email;
        $this->fromName = $name;

        return $this;
    }

    public function fromEmail(?string $email): self
    {
        $this->fromEmail = $email;

        return $this;
    }

    public function fromName(?string $name): self
    {
        $this->fromName = $name;

        return $this;
    }

    public function replyTo(?string $replyTo): self
    {
        $this->replyTo = $replyTo;

        return $this;
    }

    /**
     * @param list<string>|null $cc
     */
    public function cc(?array $cc): self
    {
        $this->cc = $cc;

        return $this;
    }

    public function addCc(string $address): self
    {
        $this->cc ??= [];
        $this->cc[] = $address;

        return $this;
    }

    /**
     * @param list<string>|null $bcc
     */
    public function bcc(?array $bcc): self
    {
        $this->bcc = $bcc;

        return $this;
    }

    public function addBcc(string $address): self
    {
        $this->bcc ??= [];
        $this->bcc[] = $address;

        return $this;
    }

    /**
     * @param list<Attachment>|null $attachments
     */
    public function attachments(?array $attachments): self
    {
        $this->attachments = $attachments;

        return $this;
    }

    public function attach(Attachment $attachment): self
    {
        $this->attachments ??= [];
        $this->attachments[] = $attachment;

        return $this;
    }

    /**
     * @param array<string, string>|null $headers
     */
    public function headers(?array $headers): self
    {
        $this->headers = $headers;

        return $this;
    }

    public function header(string $name, string $value): self
    {
        $this->headers ??= [];
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * @param list<string>|null $tags
     */
    public function tags(?array $tags): self
    {
        $this->tags = $tags;

        return $this;
    }

    public function tag(string $tag): self
    {
        $this->tags ??= [];
        $this->tags[] = $tag;

        return $this;
    }

    /**
     * @param array<string, mixed>|null $metadata
     */
    public function metadata(?array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function trackOpens(?bool $trackOpens): self
    {
        $this->trackOpens = $trackOpens;

        return $this;
    }

    public function trackClicks(?bool $trackClicks): self
    {
        $this->trackClicks = $trackClicks;

        return $this;
    }

    public function priority(Priority|string|null $priority): self
    {
        if (\is_string($priority)) {
            $priority = Priority::tryFrom($priority)
                ?? throw new InvalidArgumentException(\sprintf('priority must be one of: normal, critical; "%s" given.', $priority));
        }
        $this->priority = $priority;

        return $this;
    }

    /**
     * @param int|null $seconds 60 to 604800
     */
    public function expiresIn(?int $seconds): self
    {
        $this->expiresIn = $seconds;

        return $this;
    }

    public function sendAt(?\DateTimeInterface $sendAt): self
    {
        $this->sendAt = $sendAt === null ? null : \DateTimeImmutable::createFromInterface($sendAt);

        return $this;
    }

    public function build(): SendRequest
    {
        return new SendRequest(
            to: $this->to,
            subject: $this->subject,
            html: $this->html,
            text: $this->text,
            template: $this->template,
            variables: $this->variables,
            fromEmail: $this->fromEmail,
            fromName: $this->fromName,
            replyTo: $this->replyTo,
            cc: $this->cc,
            bcc: $this->bcc,
            attachments: $this->attachments,
            headers: $this->headers,
            tags: $this->tags,
            metadata: $this->metadata,
            trackOpens: $this->trackOpens,
            trackClicks: $this->trackClicks,
            priority: $this->priority,
            expiresIn: $this->expiresIn,
            sendAt: $this->sendAt,
        );
    }
}
