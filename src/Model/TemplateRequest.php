<?php

declare(strict_types=1);

namespace SenderTR\Model;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Validate;

/**
 * Request body of POST /templates (the `TemplateCreateRequest` schema: key,
 * name, subject and html or text are required) and of PUT /templates/{key}
 * (the `TemplateVersionRequest` schema: every field optional, key not sent).
 *
 * For PUT, a null property is not sent, so the active version's value is kept.
 * To clear from_email, from_name, reply_to, html or text pass an empty string
 * (html or text must remain; the subject cannot be cleared).
 */
final readonly class TemplateRequest
{
    /** The `key` pattern of the spec. */
    public const string KEY_PATTERN = '/^[a-z0-9][a-z0-9_.-]{1,63}$/';

    public function __construct(
        public ?string $key = null,
        public ?string $name = null,
        public ?string $subject = null,
        public ?string $html = null,
        public ?string $text = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
    ) {
        if ($key !== null) {
            self::assertKey($key);
        }
    }

    public static function assertKey(string $key): string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException(\sprintf(
                'The template key must match %s (lowercase letters, digits, "_", "." and "-", 2 to 64 characters), "%s" given.',
                self::KEY_PATTERN,
                $key,
            ));
        }

        return $key;
    }

    /**
     * The POST /templates body. Throws when a required field is missing.
     *
     * @return array<string, string>
     */
    public function toCreateArray(): array
    {
        foreach (['key' => $this->key, 'name' => $this->name, 'subject' => $this->subject] as $field => $value) {
            if ($value === null || $value === '') {
                throw new InvalidArgumentException(\sprintf('Creating a template needs "%s".', $field));
            }
        }
        if ($this->html === null && $this->text === null) {
            throw new InvalidArgumentException('Creating a template needs "html" or "text".');
        }

        return ['key' => (string) $this->key] + $this->toVersionArray();
    }

    /**
     * The PUT /templates/{key} body (without `key`), omitting unset fields.
     *
     * @return array<string, string>
     */
    public function toVersionArray(): array
    {
        return Validate::withoutNulls([
            'name' => $this->name,
            'subject' => $this->subject,
            'html' => $this->html,
            'text' => $this->text,
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'reply_to' => $this->replyTo,
        ]);
    }
}
