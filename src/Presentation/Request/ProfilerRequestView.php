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

namespace Lemonade\Profiler\Presentation\Request;

use Lemonade\Profiler\Capture\CapturedMark;
use Lemonade\Profiler\Capture\CapturedRendering;
use Lemonade\Profiler\Presentation\ProfilerTranslator;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimelineInterval;
use Lemonade\Profiler\Profile;

/**
 * Provides the complete object contract consumed by the request detail template
 */
final readonly class ProfilerRequestView
{
    /**
     * Creates prepared request detail presentation data
     *
     * @param list<ProfilerQueryView> $queries
     * @param list<ProfilerTimelineInterval> $intervals
     * @param list<ProfilerTimeBreakdownItem> $breakdown
     */
    public function __construct(
        private Profile $profile,
        private ProfilerTranslator $translator,
        private array $queries,
        private array $intervals,
        private array $breakdown,
        private ProfilerComparisonView $comparison,
    ) {}

    /**
     * Returns the profiled request snapshot
     */
    public function getProfile(): Profile
    {
        return $this->profile;
    }

    /**
     * Returns prepared query presentations in execution order
     *
     * @return list<ProfilerQueryView>
     */
    public function getQueries(): array
    {
        return $this->queries;
    }

    /**
     * Returns captured rendering intervals in invocation order
     *
     * @return list<CapturedRendering>
     */
    public function getRenderings(): array
    {
        return $this->profile->getRenderings();
    }

    /**
     * Returns captured framework checkpoints in execution order
     *
     * @return list<CapturedMark>
     */
    public function getMarks(): array
    {
        return $this->profile->getMarks();
    }

    /**
     * Returns runtime metadata panels in their stable display order
     *
     * @return list<ProfilerDiagnosticPanel>
     */
    public function getDiagnosticPanels(): array
    {
        $diagnostics = $this->profile->getDiagnostics();

        return [
            new ProfilerDiagnosticPanel('session', 'session.title', $diagnostics->getSession()),
            new ProfilerDiagnosticPanel('server', 'server.title', $diagnostics->getServer()),
            new ProfilerDiagnosticPanel('composer', 'composer.title', $diagnostics->getComposer()),
        ];
    }

    /**
     * Returns prepared request timeline intervals
     *
     * @return list<ProfilerTimelineInterval>
     */
    public function getIntervals(): array
    {
        return $this->intervals;
    }

    /**
     * Returns non-overlapping request time portions
     *
     * @return list<ProfilerTimeBreakdownItem>
     */
    public function getBreakdown(): array
    {
        return $this->breakdown;
    }

    /**
     * Returns prepared historical comparison values
     */
    public function getComparison(): ProfilerComparisonView
    {
        return $this->comparison;
    }

    /**
     * Returns metadata text or its localized unavailable label
     */
    public function getDisplayValue(?string $value): string
    {
        return $value ?? $this->translator->translate('common.unavailable');
    }
}
