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

namespace Lemonade\Profiler\History;

/**
 * Carries one bounded cursor page and its navigation state
 */
final readonly class ProfileHistoryPage
{
    /**
     * Creates one newest-first page of retained summaries
     *
     * @param list<ProfileSummary> $profiles
     */
    public function __construct(
        private array $profiles,
        private ProfileHistoryFilter $filter,
        private ?ProfileHistoryCursor $anchor,
        private bool $hasPrevious,
        private bool $hasNext,
    ) {}

    /**
     * Returns summaries rendered on this page
     *
     * @return list<ProfileSummary>
     */
    public function getProfiles(): array
    {
        return $this->profiles;
    }

    /**
     * Returns the active server-side filters
     */
    public function getFilter(): ProfileHistoryFilter
    {
        return $this->filter;
    }

    /**
     * Returns the fixed newest navigation boundary
     */
    public function getAnchor(): ?ProfileHistoryCursor
    {
        return $this->anchor;
    }

    /**
     * Returns a cursor for the adjacent newer page when one exists
     */
    public function getPreviousCursor(): ?ProfileHistoryCursor
    {
        return $this->hasPrevious && $this->profiles !== []
            ? ProfileHistoryCursor::fromProfile($this->profiles[0])
            : null;
    }

    /**
     * Returns a cursor for the adjacent older page when one exists
     */
    public function getNextCursor(): ?ProfileHistoryCursor
    {
        return $this->hasNext && $this->profiles !== []
            ? ProfileHistoryCursor::fromProfile($this->profiles[array_key_last($this->profiles)])
            : null;
    }
}
