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

/**
 * Carries historical request averages and current differences
 */
final readonly class ProfileComparison
{
    /**
     * Creates a historical request comparison
     */
    public function __construct(
        private int $count,
        private float $averageDurationMs,
        private ?float $durationPercent,
        private float $averageSqlCount,
        private float $sqlDifference,
        private float $averageSqlMs,
    ) {}

    /**
     * Returns the number of historical requests
     */
    public function getCount(): int
    {
        return $this->count;
    }

    /**
     * Returns average historical request duration
     */
    public function getAverageDurationMs(): float
    {
        return $this->averageDurationMs;
    }

    /**
     * Returns current duration difference as a percentage
     */
    public function getDurationPercent(): ?float
    {
        return $this->durationPercent;
    }

    /**
     * Returns average historical SQL query count
     */
    public function getAverageSqlCount(): float
    {
        return $this->averageSqlCount;
    }

    /**
     * Returns current SQL query-count difference
     */
    public function getSqlDifference(): float
    {
        return $this->sqlDifference;
    }

    /**
     * Returns average historical SQL duration
     */
    public function getAverageSqlMs(): float
    {
        return $this->averageSqlMs;
    }
}
