<?php

declare(strict_types=1);

/*
 * This file is part of the Lemonade Framework.
 *
 * (c) Jan Mudrak <honzamudrak@gmail.com>
 *
 * This source file is licensed under the Apache License, Version 2.0.
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Lemonade\Profiler\Http;

use Lemonade\Framework\Http\HttpStatus;
use Lemonade\Framework\Http\Request\HttpMethod;
use Lemonade\Profiler\History\ProfileHistoryCursor;
use Lemonade\Profiler\History\ProfileHistoryFilter;
use Lemonade\Profiler\History\ProfileHistoryQuery;
use Lemonade\Profiler\Presentation\Asset\ProfilerAssets;
use Lemonade\Profiler\Presentation\ProfilerTranslator;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\ProfileStore;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Serves a fixed set of local diagnostic resources without application routing or sessions.
 */
final readonly class ProfilerRequestHandler implements RequestHandlerInterface
{
    /**
     * Uses root-safe read services; the handler holds no current request state.
     */
    public function __construct(
        private ProfilerConfig $config,
        private ProfileStore $store,
        private ProfilerUi $ui,
        private ProfilerAssets $assets,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    /**
     * Exposes enabled GET/HEAD resources; expired or invalid profile IDs return 404.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        parse_str($request->getUri()->getQuery(), $query);
        $explicit = $query['lang'] ?? null;
        $locale = ProfilerTranslator::choose(is_string($explicit) ? $explicit : null, $request->getHeaderLine('Accept-Language'));
        $translator = new ProfilerTranslator($locale);
        if (!$this->config->enabled()) {
            return $this->response(HttpStatus::NOT_FOUND, $translator->translate('errors.not_found'));
        }
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $this->response(HttpStatus::METHOD_NOT_ALLOWED, $translator->translate('errors.method_not_allowed'))->withHeader('Allow', 'GET, HEAD');
        }
        $path = substr($request->getUri()->getPath(), strlen(ProfilerConfig::CONFIG_PREFIX));
        $response = match (true) {
            $path === '' || $path === '/' => $this->history($translator, $query),
            str_starts_with($path, '/assets/') => $this->asset(
                name: substr($path, strlen('/assets/')),
                translator: $translator,
            ),
            preg_match('~^/request/([a-f0-9]{32})$~D', $path, $parts) === 1 => $this->detail($parts[1], $translator),
            default => $this->notFound($translator),
        };

        return $request->getMethod() === 'HEAD'
            ? $response->withBody($this->streams->createStream(''))
            : $response;
    }

    /**
     * Reads retained snapshots before rendering the history page; storage failures become 503.
     *
     * @param array<array-key, mixed> $query
     */
    private function history(ProfilerTranslator $translator, array $query): ResponseInterface
    {
        try {
            $page = $this->store->historyPage($this->historyQuery($query));
        } catch (Throwable) {
            return $this->storageUnavailable($translator);
        }

        return $this->response(
            status: HttpStatus::OK,
            body: $this->ui->history($page, $translator->locale()),
            allowForms: true,
            allowScripts: true,
        );
    }

    /**
     * Converts untrusted URL values into one bounded cursor history query
     *
     * @param array<array-key, mixed> $query
     */
    private function historyQuery(array $query): ProfileHistoryQuery
    {
        $search = is_string($query['search'] ?? null) ? trim($query['search']) : '';
        if (strlen($search) > 200 || !mb_check_encoding($search, 'UTF-8')) {
            $search = '';
        }

        $statusValue = $query['status'] ?? null;
        $status = is_string($statusValue) && preg_match('/^[1-5][0-9]{2}$/D', $statusValue) === 1
            ? HttpStatus::tryFrom((int) $statusValue)
            : null;

        $methodValue = $query['method'] ?? null;
        $method = is_string($methodValue) ? HttpMethod::tryFrom(strtoupper(trim($methodValue))) : null;

        $periodValue = $query['period'] ?? null;
        $period = is_string($periodValue) && in_array($periodValue, ['15', '30', '60'], true)
            ? (int) $periodValue
            : null;
        $before = ProfileHistoryCursor::parse($query['before'] ?? null);
        $after = $before === null ? ProfileHistoryCursor::parse($query['after'] ?? null) : null;

        return new ProfileHistoryQuery(
            filter: new ProfileHistoryFilter($search, $status, $method, $period),
            anchor: ProfileHistoryCursor::parse($query['anchor'] ?? null),
            before: $before,
            after: $after,
        );
    }

    /**
     * Reads one validated profile ID and renders its detail page when still retained.
     */
    private function detail(string $id, ProfilerTranslator $translator): ResponseInterface
    {
        try {
            $profile = $this->store->find($id);
            $history = $this->store->history();
        } catch (Throwable) {
            return $this->storageUnavailable($translator);
        }

        return $profile === null
            ? $this->response(HttpStatus::NOT_FOUND, $translator->translate('errors.profile_unavailable'))
            : $this->response(
                HttpStatus::OK,
                $this->ui->profile($profile, $translator->locale(), $history),
                allowScripts: true,
            );
    }

    /**
     * Serves only package assets named in the fixed allowlist
     */
    private function asset(string $name, ProfilerTranslator $translator): ResponseInterface
    {
        $asset = $this->assets->load($name);
        if ($asset === null) {
            return $this->notFound($translator);
        }

        return $this->response(
            status: HttpStatus::OK,
            body: $asset->getContent(),
            type: $asset->getContentType(),
        );
    }

    /**
     * Returns a localized response for unknown or disabled profiler URLs.
     */
    private function notFound(ProfilerTranslator $translator): ResponseInterface
    {
        return $this->response(HttpStatus::NOT_FOUND, $translator->translate('errors.not_found'));
    }

    /**
     * Reports a storage read failure without exposing its internal cause.
     */
    private function storageUnavailable(ProfilerTranslator $translator): ResponseInterface
    {
        return $this->response(HttpStatus::SERVICE_UNAVAILABLE, $translator->translate('errors.storage_unavailable'));
    }

    /**
     * Applies the same private-resource security headers to every handler response.
     */
    private function response(
        HttpStatus $status,
        string $body,
        string $type = 'text/html; charset=utf-8',
        bool $allowForms = false,
        bool $allowScripts = false,
    ): ResponseInterface {
        $csp = "default-src 'none'; style-src 'self'; img-src 'self';"
            . ($allowScripts ? " script-src 'self';" : '')
            . " frame-ancestors 'self'; base-uri 'none'; form-action " . ($allowForms ? "'self'" : "'none'");
        return $this->responses->createResponse($status->value)
            ->withHeader('Content-Type', $type)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Content-Security-Policy', $csp)
            ->withBody($this->streams->createStream($body));
    }
}
