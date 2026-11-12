<?php

declare(strict_types=1);

namespace SenderTR\Message;

use Psr\Http\Message\StreamInterface;
use SenderTR\Exception\InvalidArgumentException;

/**
 * An attachment of a SendRequest. The content is held base64-encoded, as the
 * API expects it. Create one from a file path, a stream or raw bytes.
 */
final readonly class Attachment
{
    /**
     * @param string      $content     the base64-encoded content
     * @param string|null $contentType the MIME type, e.g. application/pdf
     */
    public function __construct(
        public string $filename,
        public string $content,
        public ?string $contentType = null,
    ) {
        if (trim($filename) === '') {
            throw new InvalidArgumentException('The attachment filename must not be empty.');
        }
        if (base64_decode($content, true) === false) {
            throw new InvalidArgumentException(\sprintf('The content of attachment "%s" is not valid base64.', $filename));
        }
    }

    /**
     * Reads and encodes a file. The filename defaults to the file's base name
     * and the content type is detected with ext-fileinfo when available.
     */
    public static function fromPath(string $path, ?string $filename = null, ?string $contentType = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(\sprintf('The attachment file "%s" does not exist or is not readable.', $path));
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException(\sprintf('The attachment file "%s" could not be read.', $path));
        }

        if ($contentType === null && \function_exists('mime_content_type')) {
            $detected = mime_content_type($path);
            $contentType = \is_string($detected) ? $detected : null;
        }

        return self::fromContent($raw, $filename ?? basename($path), $contentType);
    }

    /**
     * Reads and encodes a PSR-7 stream or a PHP stream resource from its
     * current position to the end.
     *
     * @param StreamInterface|resource $stream
     */
    public static function fromStream(mixed $stream, string $filename, ?string $contentType = null): self
    {
        if ($stream instanceof StreamInterface) {
            $raw = $stream->getContents();
        } elseif (\is_resource($stream)) {
            $raw = stream_get_contents($stream);
            if ($raw === false) {
                throw new InvalidArgumentException(\sprintf('The stream of attachment "%s" could not be read.', $filename));
            }
        } else {
            throw new InvalidArgumentException('Attachment::fromStream() expects a PSR-7 stream or a stream resource.');
        }

        return self::fromContent($raw, $filename, $contentType);
    }

    /**
     * Encodes raw (not yet base64-encoded) bytes.
     */
    public static function fromContent(string $raw, string $filename, ?string $contentType = null): self
    {
        return new self($filename, base64_encode($raw), $contentType);
    }

    /**
     * @param array<mixed> $data wire format: filename, content (base64), content_type
     */
    public static function fromArray(array $data): self
    {
        $filename = $data['filename'] ?? null;
        $content = $data['content'] ?? null;
        $contentType = $data['content_type'] ?? null;

        if (!\is_string($filename) || !\is_string($content) || ($contentType !== null && !\is_string($contentType))) {
            throw new InvalidArgumentException('An attachment needs string "filename" and "content" (base64) fields, and an optional string "content_type".');
        }

        return new self($filename, $content, $contentType);
    }

    /**
     * @return array{filename: string, content: string, content_type?: string}
     */
    public function toArray(): array
    {
        $data = ['filename' => $this->filename, 'content' => $this->content];
        if ($this->contentType !== null) {
            $data['content_type'] = $this->contentType;
        }

        return $data;
    }
}
