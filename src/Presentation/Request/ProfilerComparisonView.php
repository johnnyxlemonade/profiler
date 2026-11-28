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

use Lemonade\Profiler\Presentation\ProfilerTranslator;
use Lemonade\Profiler\Profile;

/**
 * Prepares historical comparison values for request presentation
 */
final readonly class ProfilerComparisonView
{
    /**
     * Creates presentation values for an optional historical comparison
     */
    public function __construct(
        private Profile $profile,
        private ?ProfileComparison $comparison,
        private ProfilerTranslator $translator,
    ) {}

    /**
     * Returns historical averages when enough reference profiles exist
     */
    public function getComparison(): ?ProfileComparison
    {
        return $this->comparison;
    }

    /**
     * Returns the explanation shown when comparison data is unavailable
     */
    public function getMissingNoteKey(): string
    {
        $route = $this->profile->getRoute();
        $status = $this->profile->getStatus();

        if ($route === null || $route === '' || $status === null || $status < 100 || $status > 599) {
            return 'comparison.unavailable';
        }

        return 'comparison.insufficient';
    }

    /**
     * Returns current duration difference from the historical average
     */
    public function getDurationDifference(): ?float
    {
        return $this->comparison === null
            ? null
            : $this->profile->getDurationMs() - $this->comparison->getAverageDurationMs();
    }

    /**
     * Returns current query-count difference from the historical average
     */
    public function getSqlDifference(): ?float
    {
        return $this->comparison?->getSqlDifference();
    }

    /**
     * Returns a localized absolute duration percentage for display
     */
    public function getDurationPercentLabel(): ?string
    {
        $durationPercent = $this->comparison?->getDurationPercent();
        if ($durationPercent === null) {
            return null;
        }

        $absolutePercent = abs($durationPercent);

        return $absolutePercent < 1
            ? $this->translator->translate('overview.less_than_one_percent')
            : number_format($absolutePercent, 0, '.', '') . ' %';
    }
}
