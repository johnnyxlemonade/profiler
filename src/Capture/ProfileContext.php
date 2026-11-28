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

namespace Lemonade\Profiler\Capture;

use Lemonade\Framework\Database\Connection\DatabaseDialect;
use Lemonade\Framework\Observability\Http\HttpCheckpoint;
use Lemonade\Framework\Observability\Http\HttpMetrics;
use Lemonade\Framework\Routing\RouteMatch;
use Lemonade\Framework\Session\Config\SessionConfig;
use Lemonade\Framework\Session\Contract\SessionInterface;
use Lemonade\Profiler\Capture\Metadata\CapturedDiagnostics;
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Capture\Metadata\ComposerMetadata;
use Lemonade\Profiler\Capture\Metadata\ServerMetadata;
use Lemonade\Profiler\Capture\Metadata\SessionMetadata;
use Lemonade\Profiler\Capture\Query\CapturedBinding;
use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Capture\Query\CapturedQueryFrame;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\Profile\ProfileDetails;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Profile\ProfileRoute;
use Lemonade\Profiler\ProfilerConfig;

/**
 * Holds bounded measurements and diagnostic SQL details for one request scope
 */
final class ProfileContext
{
    private ?SessionMetadata $sessionMetadata = null;
    private ?ServerMetadata $serverMetadata = null;
    private ?ComposerMetadata $composerMetadata = null;
    private ?SessionInterface $session = null;
    private bool $active;
    private ?HttpMetrics $metrics = null;
    private float $connectionMs = 0.0;
    /**
     * @var list<CapturedMark>
     */
    private array $marks = [];
    private int $renderCount = 0;
    /**
     * @var list<CapturedQuery>
     */
    private array $queries = [];
    /**
     * @var list<RenderingCapture>
     */
    private array $renderings = [];

    /**
     * Connects capture limits and the SQL lexer without resolving a request
     */
    public function __construct(
        private readonly ProfilerConfig $config,
        private readonly SqlFingerprintNormalizer $fingerprintNormalizer,
        private readonly int|float|null $startedNs = null,
    ) {
        $this->active = $startedNs !== null;
    }

    /**
     * Retains only bounded real checkpoints supplied by the framework
     */
    public function checkpoint(HttpCheckpoint $checkpoint, float $elapsedMs): void
    {
        if ($this->active && count($this->marks) < 100) {
            $this->marks[] = new CapturedMark($checkpoint->value, $elapsedMs);
        }
    }

    /**
     * Freezes capture with the authoritative summary without recomputing request totals
     */
    public function completed(HttpMetrics $metrics): void
    {
        $this->metrics = $metrics;
        $this->active = false;
    }

    /**
     * Checks the detail limit before collecting a costly query trace
     */
    public function canCaptureQuery(): bool
    {
        return $this->active && count($this->queries) < $this->config->maxQueries();
    }

    /**
     * Retains bounded raw query details without maintaining another SQL count or duration aggregate
     * @param array<int|string, mixed> $bindings
     * @param array<int, array<string, mixed>> $trace
     */
    public function queryCompleted(string $sql, float $elapsedMs, bool $successful, array $bindings = [], ?DatabaseDialect $dialect = null, array $trace = []): void
    {
        if (!$this->active || !is_finite($elapsedMs) || $elapsedMs < 0 || count($this->queries) >= $this->config->maxQueries()) {
            return;
        }
        $normalizedSql = $this->fingerprintNormalizer->normalize(
            sql: $sql,
            maxLength: $this->config->maxSqlLength(),
            dialect: $dialect,
        );
        $this->queries[] = new CapturedQuery(
            order: count($this->queries) + 1,
            sql: self::rawSql($sql, $this->config->maxSqlLength()),
            elapsedMs: $elapsedMs,
            slow: $elapsedMs >= $this->config->slowQueryMs(),
            fingerprint: $normalizedSql === null
                ? null
                : hash('sha256', strtoupper(preg_replace('/\s+/', ' ', $normalizedSql) ?? $normalizedSql)),
            bindings: self::bindings($bindings),
            source: self::source($trace),
        );
    }

    /**
     * Keeps binding values, types and their original execution order
     *
     * @param array<int|string, mixed> $bindings
     * @return list<CapturedBinding>
     */
    private static function bindings(array $bindings): array
    {
        $captured = [];
        $position = 0;

        foreach ($bindings as $key => $value) {
            ++$position;
            $type = match (true) {
                is_string($value) => 'string',
                is_int($value) => 'int',
                is_float($value) => 'float',
                is_bool($value) => 'bool',
                $value === null => 'null',
                is_array($value) => 'array',
                is_object($value) => 'object',
                default => 'resource',
            };
            $unavailableReason = self::bindingUnavailableReason($value);
            $captured[] = new CapturedBinding(
                position: $position,
                name: is_string($key) && mb_check_encoding($key, 'UTF-8') ? $key : null,
                type: $type,
                value: $unavailableReason === null ? $value : null,
                unavailableReason: $unavailableReason,
            );
        }

        return $captured;
    }

    /**
     * Explains values which cannot cross the JSON profile boundary unchanged
     */
    private static function bindingUnavailableReason(mixed $value): ?string
    {
        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            return 'The binding value is not valid UTF-8.';
        }

        if (is_float($value) && !is_finite($value)) {
            return 'The binding value is not a finite float.';
        }

        if (!is_string($value)
            && !is_int($value)
            && !is_float($value)
            && !is_bool($value)
            && $value !== null) {
            return sprintf('The %s binding value was not converted to a scalar by the database layer.', get_debug_type($value));
        }

        return null;
    }

    /**
     * Retains the exact SQL text when it fits the configured profile boundary
     */
    private static function rawSql(string $sql, int $maxLength): ?string
    {
        if (strlen($sql) > min($maxLength, 65536) || !mb_check_encoding($sql, 'UTF-8')) {
            return null;
        }

        return $sql;
    }

    /**
     * Returns the first relevant query caller from an argument-free trace
     *
     * @param array<int, array<string, mixed>> $trace
     */
    private static function source(array $trace): ?CapturedQueryFrame
    {
        foreach ($trace as $index => $calledFrame) {
            $file = $calledFrame['file'] ?? null;
            $caller = $trace[$index + 1] ?? [];
            $class = $caller['class'] ?? null;
            $method = $caller['function'] ?? null;
            $line = $calledFrame['line'] ?? null;
            if (!is_string($file) || !is_string($method) || !is_int($line)
                || strlen($file) > 512 || strlen($method) > 128
                || ($class !== null && (!is_string($class) || strlen($class) > 256))
                || self::isInternalQueryFrame($class, $method, $file)) {
                continue;
            }

            return new CapturedQueryFrame(
                class: $class,
                method: $method,
                file: $file,
                line: $line,
            );
        }

        return null;
    }

    /**
     * Removes profiler and low-level database plumbing while keeping its caller
     */
    private static function isInternalQueryFrame(?string $class, string $method, string $file): bool
    {
        if (str_contains($file, '/profiler/src/')) {
            return true;
        }

        if ($class === null) {
            return false;
        }

        if (str_starts_with($class, 'Lemonade\\Framework\\Database\\Instrumentation\\')) {
            return true;
        }

        if (str_starts_with($class, 'Lemonade\\Framework\\Database\\Driver\\')
            && str_ends_with($class, 'Connection')) {
            return true;
        }

        if (in_array($class, [
            'Lemonade\\Framework\\Database\\Database',
            'Lemonade\\Framework\\Database\\QueryBuilder',
        ], true)) {
            return true;
        }

        return str_ends_with($class, 'DatabaseDriver')
            && in_array($method, ['query', 'cursor'], true);
    }

    /**
     * Retains connection setup time separately from the framework authoritative SQL totals
     */
    public function connectionCompleted(float $elapsedMs, bool $successful): void
    {
        if ($this->active && is_finite($elapsedMs) && $elapsedMs >= 0) {
            $this->connectionMs += $elapsedMs;
        }
    }

    /**
     * Begins one inclusive renderer interval while preserving invocation order for nesting
     */
    public function beginRendering(string $template): ?int
    {
        if (!$this->active || count($this->renderings) >= $this->config->maxRenderings()) {
            return null;
        }
        $index = count($this->renderings);
        $this->renderings[] = new RenderingCapture(
            order: ++$this->renderCount,
            template: strlen($template) <= 256 && preg_match('/^[A-Za-z0-9_.:\/-]+$/D', $template) === 1
                ? $template
                : '[unavailable]',
            startMs: $this->elapsedMs(),
        );

        return $index;
    }

    /**
     * Finishes an interval without retaining a rendered body data or exception
     */
    public function endRendering(?int $index, bool $completed): void
    {
        if ($index !== null && isset($this->renderings[$index])) {
            $rendering = $this->renderings[$index];
            $rendering->finish($this->elapsedMs() - $rendering->getStartMs(), $completed);
        }
    }

    /**
     * Creates an allowlisted snapshot without retaining request input or rendered data
     */
    public function snapshot(string $method, ?int $status, ?RouteMatch $match): Profile
    {
        $metrics = $this->metrics ?? throw new \LogicException('HTTP metrics have not been completed.');
        $renderings = array_map(
            static fn(RenderingCapture $rendering): CapturedRendering => $rendering->snapshot(),
            $this->renderings,
        );

        return new Profile(
            request: new ProfileRequest(
                id: bin2hex(random_bytes(16)),
                createdAt: (int) (microtime(true) * 1000000),
                method: preg_match('/^[A-Z]{1,16}$/D', $method) === 1 ? $method : 'UNKNOWN',
                status: $status,
                route: new ProfileRoute(
                    name: self::bounded($match?->name()),
                    path: self::bounded($match?->path()),
                    controller: self::bounded($match?->controller()),
                    action: self::bounded($match?->action()),
                ),
            ),
            metrics: new ProfileMetrics(
                durationMs: $metrics->durationMs(),
                peakBytes: $metrics->phpPeakMemoryBytes(),
                sqlCount: $metrics->sqlCount(),
                sqlMs: $metrics->sqlMs(),
                connectionMs: $this->connectionMs,
            ),
            details: new ProfileDetails(
                queries: $this->queries,
                renderings: $renderings,
                marks: $this->marks,
                diagnostics: new CapturedDiagnostics(
                    session: $this->sessionMetadata,
                    environment: new CapturedEnvironment(
                        server: $this->serverMetadata,
                        composer: $this->composerMetadata,
                    ),
                ),
            ),
        );
    }

    /**
     * Remembers only an application-resolved session without creating or starting it
     */
    public function observeSession(SessionInterface $session): void
    {
        $this->session = $session;
    }

    /**
     * Captures state before request scope cleanup without reading session values
     */
    public function captureSession(?SessionConfig $config = null): void
    {
        $this->sessionMetadata = SessionMetadata::capture($this->session, $config);
        $this->session = null;
    }

    /**
     * Captures bounded process and Composer metadata after the measured interval
     */
    public function captureRuntime(string $environment, mixed $software = null, ?string $applicationRoot = null): void
    {
        $this->serverMetadata = ServerMetadata::capture($environment, $software);
        $this->composerMetadata = ComposerMetadata::capture($applicationRoot);
    }

    /**
     * Measures an interval from the observer start timestamp or zero when none was supplied
     */
    private function elapsedMs(): float
    {
        return $this->startedNs === null ? 0.0 : (hrtime(true) - $this->startedNs) / 1_000_000;
    }

    /**
     * Keeps only short valid UTF-8 route metadata in a snapshot
     */
    private static function bounded(?string $value): ?string
    {
        return $value !== null && strlen($value) <= 512 && mb_check_encoding($value, 'UTF-8') ? $value : null;
    }
}
