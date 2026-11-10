<?php

declare(strict_types=1);

namespace SenderTR\Resource;

use SenderTR\Exception\InvalidArgumentException;
use SenderTR\Internal\Paginator;
use SenderTR\Internal\Transport;
use SenderTR\Internal\Validate;
use SenderTR\Model\Template;
use SenderTR\Response\Page;
use SenderTR\Response\Result;

/**
 * Transactional templates: GET/POST /templates, GET/PUT/DELETE /templates/{key},
 * POST /templates/{key}/activate/{version}.
 *
 * Spec v1.1.0 documents no response schemas here, so results are generic.
 */
final class Templates
{
    /**
     * @internal use Client::templates()
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * GET /templates.
     *
     * @return Page<array<string, mixed>>
     */
    public function list(): Page
    {
        return Paginator::fetch($this->transport, '/templates', [], Paginator::identity());
    }

    /**
     * POST /templates: creates a template (version 1).
     *
     * @param Template|array<string, mixed> $template
     */
    public function create(Template|array $template): Result
    {
        return $this->call('POST', '/templates', $template instanceof Template ? $template->toArray() : $template);
    }

    /**
     * GET /templates/{key}: the template and its versions.
     */
    public function get(string $key): Result
    {
        return $this->call('GET', self::path($key));
    }

    /**
     * PUT /templates/{key}: creates and activates a new version. The spec
     * documents no request body; the payload is sent as given.
     *
     * @param Template|array<string, mixed> $template
     */
    public function newVersion(string $key, Template|array $template): Result
    {
        return $this->call('PUT', self::path($key), $template instanceof Template ? $template->toArray() : $template);
    }

    /**
     * DELETE /templates/{key}.
     */
    public function delete(string $key): Result
    {
        return $this->call('DELETE', self::path($key));
    }

    /**
     * POST /templates/{key}/activate/{version}: re-activates an earlier version.
     */
    public function activate(string $key, int $version): Result
    {
        if ($version < 1) {
            throw new InvalidArgumentException(\sprintf('The template version must be a positive integer, %d given.', $version));
        }

        return $this->call('POST', self::path($key) . '/activate/' . $version);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function call(string $method, string $path, ?array $body = null): Result
    {
        $response = $this->transport->send($method, $path, body: $body);

        return new Result($response->payload, $response->status, $response->requestId);
    }

    private static function path(string $key): string
    {
        return '/templates/' . rawurlencode(Validate::nonEmpty($key, 'The template key'));
    }
}
