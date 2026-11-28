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

use InvalidArgumentException;

/**
 * Defines one anchored bidirectional history page request
 */
final readonly class ProfileHistoryQuery
{
    /**
     * Creates a history query with at most one movement cursor
     */
    public function __construct(
        private ProfileHistoryFilter $filter,
        private ?ProfileHistoryCursor $anchor = null,
        private ?ProfileHistoryCursor $before = null,
        private ?ProfileHistoryCursor $after = null,
    ) {
        if ($before !== null && $after !== null) {
            throw new InvalidArgumentException('Profile history cannot move in both directions.');
        }
    }

    /**
     * Returns active server-side filters
     */
    public function getFilter(): ProfileHistoryFilter
    {
        return $this->filter;
    }

    /**
     * Returns the newest profile visible to this navigation snapshot
     */
    public function getAnchor(): ?ProfileHistoryCursor
    {
        return $this->anchor;
    }

    /**
     * Returns the cursor after which older profiles are requested
     */
    public function getBefore(): ?ProfileHistoryCursor
    {
        return $this->before;
    }

    /**
     * Returns the cursor before which newer profiles are requested
     */
    public function getAfter(): ?ProfileHistoryCursor
    {
        return $this->after;
    }
}
