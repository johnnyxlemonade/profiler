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

use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Capture\Query\CapturedQueryFrame;

/**
 * Prepares one captured query for diagnostic presentation
 */
final readonly class ProfilerQueryView
{
    /**
     * Creates a query presentation with its grouping count and complete SQL
     */
    public function __construct(
        private CapturedQuery $query,
        private int $repeatCount,
        private string $displayedSql,
    ) {}

    /**
     * Returns the underlying captured query
     */
    public function getQuery(): CapturedQuery
    {
        return $this->query;
    }

    /**
     * Returns the number of captured queries sharing this fingerprint
     */
    public function getRepeatCount(): int
    {
        return $this->repeatCount;
    }

    /**
     * Returns complete SQL prepared for diagnostic display
     */
    public function getDisplayedSql(): string
    {
        return $this->displayedSql;
    }

    /**
     * Returns the first displayed SQL line used by the collapsed row
     */
    public function getSummarySql(): string
    {
        $firstLine = strstr($this->displayedSql, "\n", true);

        return $firstLine === false ? $this->displayedSql : $firstLine;
    }

    /**
     * Returns the first relevant captured caller
     */
    public function getSource(): ?CapturedQueryFrame
    {
        return $this->query->getSource();
    }

    /**
     * Returns the source callable formatted for presentation
     */
    public function getSourceCallable(): ?string
    {
        $source = $this->getSource();
        if ($source === null) {
            return null;
        }

        $class = $source->getClass();

        return ($class === null ? '' : $class . '::') . $source->getMethod() . '()';
    }

    /**
     * Reports whether repeated SELECT queries indicate a possible N plus one pattern
     */
    public function isSuspectedNPlusOne(): bool
    {
        return $this->repeatCount >= 3
            && preg_match('/^\s*SELECT\b/i', $this->query->getSql() ?? '') === 1;
    }
}
