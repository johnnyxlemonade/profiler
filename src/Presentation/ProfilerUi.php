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

namespace Lemonade\Profiler\Presentation;

use Lemonade\Profiler\Capture\Query\CapturedBinding;
use Lemonade\Profiler\History\ProfileHistoryPage;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Presentation\History\ProfilerHistoryView;
use Lemonade\Profiler\Presentation\Request\ProfileComparison;
use Lemonade\Profiler\Presentation\Request\ProfilerComparisonView;
use Lemonade\Profiler\Presentation\Request\ProfilerQueryView;
use Lemonade\Profiler\Presentation\Request\ProfilerRequestView;
use Lemonade\Profiler\Presentation\Request\ProfilerTimeBreakdownItem;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeline;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimelineInterval;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeRange;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\ProfilerConfig;
use Throwable;

/**
 * Renders package templates and prepares bounded toolbar data from immutable snapshots
 */
final readonly class ProfilerUi
{
    /**
     * Shares the measured interval projection between request detail and toolbar data
     */
    public function __construct(private ProfilerTimeline $timeline) {}

    /**
     * Renders one server-selected cursor page as a localized standalone page
     */
    public function history(ProfileHistoryPage $page, ProfilerLocale $locale = ProfilerLocale::En): string
    {
        $translator = new ProfilerTranslator($locale);

        return $this->render(
            template: 'history',
            translator: $translator,
            historyView: new ProfilerHistoryView(
                page: $page,
                prefix: ProfilerConfig::CONFIG_PREFIX,
                translator: $translator,
            ),
        );
    }

    /**
     * Renders the complete standalone request detail page
     *
     * @param list<ProfileSummary> $history
     */
    public function profile(Profile $profile, ProfilerLocale $locale = ProfilerLocale::En, array $history = []): string
    {
        $translator = new ProfilerTranslator($locale);
        $comparison = $this->compare($profile, $history);
        $requestView = new ProfilerRequestView(
            profile: $profile,
            translator: $translator,
            queries: $this->queryViews($profile, $translator),
            intervals: $this->timeline->intervals($profile),
            breakdown: $this->timeBreakdown($profile),
            comparison: new ProfilerComparisonView($profile, $comparison, $translator),
        );

        return $this->render(
            template: 'request',
            translator: $translator,
            requestView: $requestView,
        );
    }

    /**
     * Compares one completed profile with earlier profiles of the same route and method
     * Stored profiles have already passed finite non-negative metric validation
     *
     * @param list<ProfileSummary> $history
     */
    public function compare(Profile $current, array $history): ?ProfileComparison
    {
        if ($current->getRoute() === null || $current->getRoute() === '' || $current->getStatus() === null
            || $current->getStatus() < 100 || $current->getStatus() > 599) {
            return null;
        }

        $count = 0;
        $averageDuration = 0.0;
        $averageSqlCount = 0.0;
        $averageSqlMs = 0.0;
        foreach ($history as $candidate) {
            if ($candidate->getId() === $current->getId() || $candidate->getCreatedAt() > $current->getCreatedAt()
                || $candidate->getRoute() !== $current->getRoute() || $candidate->getMethod() !== $current->getMethod()
                || $candidate->getStatus() === null || $candidate->getStatus() < 100 || $candidate->getStatus() > 599) {
                continue;
            }

            ++$count;
            $averageDuration += ($candidate->getDurationMs() - $averageDuration) / $count;
            $averageSqlCount += ($candidate->getSqlCount() - $averageSqlCount) / $count;
            $averageSqlMs += ($candidate->getSqlMs() - $averageSqlMs) / $count;
        }

        if ($count < 5) {
            return null;
        }

        $durationPercent = $averageDuration > 0.0
            ? (($current->getDurationMs() - $averageDuration) / $averageDuration) * 100
            : null;
        return new ProfileComparison(
            count: $count,
            averageDurationMs: $averageDuration,
            durationPercent: $durationPercent !== null && is_finite($durationPercent) ? $durationPercent : null,
            averageSqlCount: $averageSqlCount,
            sqlDifference: $current->getSqlCount() - $averageSqlCount,
            averageSqlMs: $averageSqlMs,
        );
    }

    /**
     * Formats arithmetic averages and differences in query counts without integer rounding
     */
    public function queryAverage(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }
        if ($value > 0.0 && $value < 0.01) {
            return '<0.01';
        }
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * Allocates observed completed interval portions to a non-overlapping chart
     * Rendering takes precedence over inclusive controller time while uncovered time stays unassigned
     *
     * @return list<ProfilerTimeBreakdownItem>
     */
    public function timeBreakdown(Profile $profile): array
    {
        $total = $profile->getDurationMs();
        if ($total <= 0) {
            return [];
        }

        $intervals = $this->timeline->intervals($profile);
        usort(
            $intervals,
            static fn(ProfilerTimelineInterval $left, ProfilerTimelineInterval $right): int => ($right->getPhase() === 'render' ? 1 : 0)
                <=> ($left->getPhase() === 'render' ? 1 : 0),
        );
        $occupied = [];
        $durations = [];
        foreach ($intervals as $interval) {
            if ($interval->getDuration() === null || $interval->getDuration() <= 0) {
                continue;
            }
            $start = max(0.0, min($total, $interval->getStart()));
            $end = max($start, min($total, $interval->getStart() + $interval->getDuration()));
            $pieces = [new ProfilerTimeRange($start, $end)];
            foreach ($occupied as $usedRange) {
                $remaining = [];
                foreach ($pieces as $piece) {
                    array_push($remaining, ...$piece->without($usedRange));
                }
                $pieces = $remaining;
            }
            foreach ($pieces as $piece) {
                if ($piece->getDuration() > 0.0) {
                    $occupied[] = $piece;
                    $phase = $interval->getPhase();
                    $durations[$phase] = ($durations[$phase] ?? 0.0) + $piece->getDuration();
                }
            }
        }

        $breakdown = [];
        foreach ($durations as $phase => $duration) {
            $breakdown[] = new ProfilerTimeBreakdownItem(
                phase: $phase,
                duration: $duration,
                percent: 100 * $duration / $total,
            );
        }
        return $breakdown;
    }

    /**
     * Returns measured totals and static route metadata for response headers
     * @return array<string, int|float|string|null>
     */
    public function summary(Profile $profile): array
    {
        return [
            'id' => $profile->getId(),
            'method' => $profile->getMethod(),
            'status' => $profile->getStatus(),
            'route' => $profile->getRoute(),
            'path' => $profile->getPath(),
            'duration_ms' => $profile->getDurationMs(),
            'peak_bytes' => $profile->getPeakBytes(),
            'sql_count' => $profile->getSqlCount(),
            'sql_ms' => $profile->getSqlMs(),
        ];
    }

    /**
     * Supplies bounded diagnostic details to the current page without another network request
     * @return array<string, mixed>
     */
    public function toolbarData(Profile $profile): array
    {
        $longest = null;
        foreach ($profile->getQueries() as $query) {
            if ($longest === null || $query->getElapsedMs() > $longest['elapsed_ms']) {
                $longest = [
                    'sql' => $this->completeSql($query->getSql(), $query->getBindings()),
                    'elapsed_ms' => $query->getElapsedMs(),
                ];
            }
        }
        $runtime = $profile->getDiagnostics()->getServer();
        $server = [];
        $server['php_version'] = $runtime?->getPhpVersion();
        $server['php_sapi'] = $runtime?->getPhpSapi();
        $server['memory_limit'] = $runtime?->getMemoryLimit();
        $server['max_execution_time'] = $runtime?->getMaxExecutionTime();
        $server['timezone'] = $runtime?->getTimezone();
        $server['web_server'] = $runtime?->getWebServer();
        $server['os'] = $runtime?->getOs();
        $server['environment'] = $runtime?->getEnvironment();
        $server['framework_version'] = $runtime?->getFrameworkVersion();
        return $this->summary($profile) + [
            'server' => $server,
            'controller' => $profile->getController(),
            'action' => $profile->getAction(),
            'phases' => array_slice($this->toolbarTimelineData($profile), 0, 12),
            'longest' => $longest,
            'i18n' => ProfilerTranslator::dictionaries(),
        ];
    }

    /**
     * Escapes all dynamic template text and attribute values
     */
    public function escape(string|int|float|null $value): string
    {
        return htmlspecialchars((string) ($value ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Formats durations consistently without discarding sub-millisecond measurements
     */
    public function ms(float $value): string
    {
        if ($value === 0.0) {
            return '0 µs';
        }
        if ($value >= 1.0) {
            return number_format($value, 2, '.', '') . ' ms';
        }
        $microseconds = number_format($value * 1000, 2, '.', '');
        return $microseconds === '0.00' ? '<0.01 µs' : $microseconds . ' µs';
    }

    /**
     * Displays the process peak recorded by PHP in MiB
     */
    public function memory(int $bytes): string
    {
        return number_format($bytes / 1048576, 1, '.', '') . ' MiB';
    }

    /**
     * Substitutes captured scalar bindings into SQL for diagnostic display
     *
     * @param list<CapturedBinding> $bindings
     */
    public function completeSql(?string $sql, array $bindings): ?string
    {
        if ($sql === null) {
            return $sql;
        }

        $namedBindings = [];
        foreach ($bindings as $binding) {
            if ($binding->getName() !== null) {
                $namedBindings[ltrim($binding->getName(), ':')] = $binding;
            }
        }

        $completeSql = '';
        $length = strlen($sql);
        $position = 0;

        for ($index = 0; $index < $length;) {
            $character = $sql[$index];
            $commentEnd = self::sqlCommentEnd($sql, $index);
            if ($commentEnd !== null) {
                $completeSql .= substr($sql, $index, $commentEnd - $index);
                $index = $commentEnd;
                continue;
            }

            if (str_contains("'\"`[", $character)) {
                $quotedEnd = self::quotedSqlEnd($sql, $index, $character === '[' ? ']' : $character);
                $completeSql .= substr($sql, $index, $quotedEnd - $index);
                $index = $quotedEnd;
                continue;
            }

            if ($character === '?') {
                $binding = $bindings[$position] ?? null;
                $completeSql .= self::sqlBindingOrReason($binding, '?');
                ++$position;
                ++$index;
                continue;
            }

            if ($character === ':' && ($sql[$index + 1] ?? '') !== ':'
                && preg_match('/\G:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $match, 0, $index) === 1) {
                $placeholder = $match[0];
                $binding = $namedBindings[$match[1]] ?? null;
                $completeSql .= self::sqlBindingOrReason($binding, $placeholder);
                $index += strlen($placeholder);
                continue;
            }

            $completeSql .= $character;
            ++$index;
        }

        return $completeSql;
    }

    /**
     * Finds the end of a quoted SQL token while preserving dialect escapes
     */
    private static function quotedSqlEnd(string $sql, int $start, string $quote): int
    {
        $length = strlen($sql);
        for ($index = $start + 1; $index < $length; ++$index) {
            if ($sql[$index] === '\\') {
                ++$index;
                continue;
            }

            if ($sql[$index] !== $quote) {
                continue;
            }

            if (($sql[$index + 1] ?? '') === $quote) {
                ++$index;
                continue;
            }

            return $index + 1;
        }

        return $length;
    }

    /**
     * Finds the end of an SQL comment which must not receive placeholder substitution
     */
    private static function sqlCommentEnd(string $sql, int $start): ?int
    {
        $prefix = substr($sql, $start, 2);
        if ($prefix === '--' || $sql[$start] === '#') {
            $end = strpos($sql, "\n", $start);

            return $end === false ? strlen($sql) : $end;
        }

        if ($prefix !== '/*') {
            return null;
        }

        $end = strpos($sql, '*/', $start + 2);

        return $end === false ? strlen($sql) : $end + 2;
    }

    /**
     * Formats one available binding as an SQL literal
     */
    private static function sqlBinding(CapturedBinding $binding): ?string
    {
        if ($binding->getUnavailableReason() !== null) {
            return null;
        }

        return match ($binding->getType()) {
            'string' => "'" . str_replace("'", "''", (string) $binding->getValue()) . "'",
            'int' => (string) $binding->getValue(),
            'float' => (string) json_encode($binding->getValue(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            'bool' => $binding->getValue() === true ? 'TRUE' : 'FALSE',
            'null' => 'NULL',
            default => null,
        };
    }

    /**
     * Formats a binding or explains why its placeholder remains unresolved
     */
    private static function sqlBindingOrReason(?CapturedBinding $binding, string $placeholder): string
    {
        if ($binding !== null) {
            $formatted = self::sqlBinding($binding);
            if ($formatted !== null) {
                return $formatted;
            }
        }

        $reason = $binding?->getUnavailableReason()
            ?? 'The database layer did not provide a binding value.';
        $safeReason = str_replace('*/', '* /', $reason);

        return $placeholder . ' /* binding unavailable: ' . $safeReason . ' */';
    }

    /**
     * Converts timeline objects to the toolbar JSON boundary
     *
     * @return list<array{phase:string, start:float, duration:float|null, template:string|null, label_key:string}>
     */
    private function toolbarTimelineData(Profile $profile): array
    {
        return array_map(
            static fn(ProfilerTimelineInterval $interval): array => [
                'phase' => $interval->getPhase(),
                'start' => $interval->getStart(),
                'duration' => $interval->getDuration(),
                'template' => $interval->getTemplate(),
                'label_key' => $interval->getLabelKey(),
            ],
            $this->timeline->intervals($profile),
        );
    }

    /**
     * Prepares grouped query rows for request presentation
     *
     * @return list<ProfilerQueryView>
     */
    private function queryViews(Profile $profile, ProfilerTranslator $translator): array
    {
        $queryCounts = [];
        foreach ($profile->getQueries() as $query) {
            $fingerprint = $query->getFingerprint();
            if ($fingerprint !== null) {
                $queryCounts[$fingerprint] = ($queryCounts[$fingerprint] ?? 0) + 1;
            }
        }

        $queryViews = [];
        foreach ($profile->getQueries() as $query) {
            $fingerprint = $query->getFingerprint();
            $repeatCount = $fingerprint === null ? 0 : ($queryCounts[$fingerprint] ?? 0);
            $displayedSql = $this->completeSql($query->getSql(), $query->getBindings())
                ?? $translator->translate('database.sql_unavailable');
            $queryViews[] = new ProfilerQueryView(
                query: $query,
                repeatCount: $repeatCount,
                displayedSql: $displayedSql,
            );
        }

        return $queryViews;
    }

    /**
     * Renders a package-owned template and restores the output buffer after failures
     */
    private function render(
        string $template,
        ProfilerTranslator $translator,
        ?ProfilerRequestView $requestView = null,
        ?ProfilerHistoryView $historyView = null,
    ): string {
        $prefix = ProfilerConfig::CONFIG_PREFIX;
        $locale = $translator->locale();
        $localeCode = $locale->value;
        $cs = ProfilerLocale::Cs->value;
        $en = ProfilerLocale::En->value;
        $tr = fn(string $key, array $parameters = []): string => $this->escape($translator->translate($key, $parameters));
        $level = ob_get_level();
        ob_start();
        try {
            include __DIR__ . '/../../resources/views/' . $template . '.php';
            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $exception;
        }
    }
}
