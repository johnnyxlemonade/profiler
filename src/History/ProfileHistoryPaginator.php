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
 * Selects stable bidirectional cursor pages from newest-first profile summaries
 */
final readonly class ProfileHistoryPaginator
{
    /**
     * Number of summaries returned by one cursor history page
     */
    private const int HISTORY_PAGE_SIZE = 25;

    /**
     * Selects one anchored page from retained summaries
     *
     * @param iterable<ProfileSummary> $summaries
     */
    public function paginate(
        iterable $summaries,
        ProfileHistoryQuery $query,
        int $nowMilliseconds,
    ): ProfileHistoryPage {
        $anchor = $query->getAnchor();
        $before = $query->getBefore();
        $after = $query->getAfter();
        $profiles = [];
        $hasPrevious = false;
        $hasNext = false;

        foreach ($summaries as $summary) {
            $anchor ??= ProfileHistoryCursor::fromProfile($summary);
            if ($anchor->isProfileNewer($summary)
                || !$query->getFilter()->matches($summary, $nowMilliseconds)) {
                continue;
            }

            if ($after !== null) {
                if ($after->isProfileNewer($summary)) {
                    $profiles[] = $summary;
                    if (count($profiles) > self::HISTORY_PAGE_SIZE) {
                        array_shift($profiles);
                        $hasPrevious = true;
                    }

                    continue;
                }

                $hasNext = true;
                break;
            }

            if ($before !== null && !$before->isProfileOlder($summary)) {
                $hasPrevious = true;
                continue;
            }

            if (count($profiles) < self::HISTORY_PAGE_SIZE) {
                $profiles[] = $summary;
                continue;
            }

            $hasNext = true;
            break;
        }

        return new ProfileHistoryPage(
            profiles: $profiles,
            filter: $query->getFilter(),
            anchor: $anchor,
            hasPrevious: $hasPrevious,
            hasNext: $hasNext,
        );
    }
}
