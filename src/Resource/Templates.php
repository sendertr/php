<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Deletion;
use SenderTR\Model\Template;
use SenderTR\Model\TemplateRequest;
use SenderTR\Model\TemplateSummary;
use SenderTR\Response\Page;

/**
 * Transactional templates (ability `templates`; sending with a template needs
 * only `send`): GET/POST /templates,
 * GET/PUT/DELETE /templates/{key}, POST /templates/{key}/activate/{version}.
 */
final class Templates
{
    private const array CREATE_FIELDS = ['key', 'name', 'subject', 'html', 'text', 'from_email', 'from_name', 'reply_to'];
    private const array VERSION_FIELDS = ['name', 'subject', 'html', 'text', 'from_email', 'from_name', 'reply_to'];

    /**
     * @internal use Client::templates()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /templates, sorted by key. Not paginated (at most 200 per account):
     * the Page has no meta, and Page::result() holds `meta.total`/`meta.limit`.
     *
     * @return Page<TemplateSummary>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/templates', [], static fn(array $item): TemplateSummary => TemplateSummary::fromArray($item));
    }

    /**
     * POST /templates: creates a template (version 1). An existing key is
     * answered with 409 `template_exists`, the account limit with 422 `template_limit`.
     *
     * @param TemplateRequest|array<string, mixed> $template
     */
    public function create(TemplateRequest|array $template): Template
    {
        $body = $template instanceof TemplateRequest
            ? $template->toCreateArray()
            : Validate::onlyKeys(Validate::map($template, 'The template'), self::CREATE_FIELDS, 'POST /templates');
        $response = $this->transport->send('POST', '/templates', body: $body);

        return Template::fromArray($response->data('POST /templates'), $response->requestId);
    }

    /**
     * GET /templates/{key}: the template, its variables and versions.
     */
    public function get(string $key): Template
    {
        $response = $this->transport->get(self::path($key));

        return Template::fromArray($response->data('GET /templates/{key}'), $response->requestId);
    }

    /**
     * PUT /templates/{key}: creates and activates a new version. Fields not
     * given are kept from the active version; a field given as null (in the
     * array form) or "" is cleared. Equal content creates no version and sets
     * Template::$unchanged. At 50 versions the oldest inactive one is deleted.
     *
     * @param TemplateRequest|array<string, mixed> $template the key of a TemplateRequest is ignored
     */
    public function newVersion(string $key, TemplateRequest|array $template): Template
    {
        $body = $template instanceof TemplateRequest
            ? $template->toVersionArray()
            : Validate::onlyKeys(Validate::map($template, 'The template'), self::VERSION_FIELDS, 'PUT /templates/{key}');
        $response = $this->transport->send('PUT', self::path($key), body: $body);

        return Template::fromArray($response->data('PUT /templates/{key}'), $response->requestId);
    }

    /**
     * DELETE /templates/{key}.
     */
    public function delete(string $key): Deletion
    {
        $response = $this->transport->send('DELETE', self::path($key));

        return Deletion::fromArray($response->object('DELETE /templates/{key}'), $response->requestId);
    }

    /**
     * POST /templates/{key}/activate/{version}: re-activates an earlier version.
     */
    public function activate(string $key, int $version): Template
    {
        if ($version < 1) {
            throw new InvalidArgumentException(\sprintf('The template version must be a positive integer, %d given.', $version));
        }

        $response = $this->transport->send('POST', self::path($key) . '/activate/' . $version);

        return Template::fromArray($response->data('POST /templates/{key}/activate/{version}'), $response->requestId);
    }

    private static function path(string $key): string
    {
        return '/templates/' . TemplateRequest::assertKey($key);
    }
}
