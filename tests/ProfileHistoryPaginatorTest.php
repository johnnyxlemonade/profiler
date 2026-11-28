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

namespace Lemonade\Profiler\Tests;

use Lemonade\Profiler\History\ProfileHistoryFilter;
use Lemonade\Profiler\History\ProfileHistoryPaginator;
use Lemonade\Profiler\History\ProfileHistoryQuery;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Profile\ProfileRoute;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;
use PHPUnit\Framework\TestCase;

/**
 * Verifies stable bidirectional cursor pagination of profile summaries
 */
final class ProfileHistoryPaginatorTest extends TestCase
{
    /**
     * Keeps an anchored first page stable while navigating back from older records
     */
    public function testReturnsStableAnchoredPages(): void
    {
        $summaries = [];
        for ($sequence = 0; $sequence < 30; ++$sequence) {
            $summaries[] = $this->summary($sequence + 1, 1_000_000 - $sequence);
        }

        $paginator = new ProfileHistoryPaginator();
        $filter = new ProfileHistoryFilter();
        $firstPage = $paginator->paginate(
            summaries: $summaries,
            query: new ProfileHistoryQuery($filter),
            nowMilliseconds: 1000,
        );
        $secondPage = $paginator->paginate(
            summaries: $summaries,
            query: new ProfileHistoryQuery(
                filter: $filter,
                anchor: $firstPage->getAnchor(),
                before: $firstPage->getNextCursor(),
            ),
            nowMilliseconds: 1000,
        );

        $newest = $this->summary(31, 1_000_001);
        $returnedPage = $paginator->paginate(
            summaries: [$newest, ...$summaries],
            query: new ProfileHistoryQuery(
                filter: $filter,
                anchor: $secondPage->getAnchor(),
                after: $secondPage->getPreviousCursor(),
            ),
            nowMilliseconds: 1000,
        );

        self::assertCount(25, $firstPage->getProfiles());
        self::assertNull($firstPage->getPreviousCursor());
        self::assertNotNull($firstPage->getNextCursor());
        self::assertCount(5, $secondPage->getProfiles());
        self::assertNotNull($secondPage->getPreviousCursor());
        self::assertNull($secondPage->getNextCursor());
        self::assertSame(
            $this->ids($firstPage->getProfiles()),
            $this->ids($returnedPage->getProfiles()),
        );
    }

    /**
     * Creates one valid lightweight profile summary
     */
    private function summary(int $sequence, int $createdAt): ProfileSummary
    {
        return new ProfileSummary(
            request: new ProfileRequest(
                id: str_pad(dechex($sequence), 32, '0', STR_PAD_LEFT),
                createdAt: $createdAt,
                method: 'GET',
                status: 200,
                route: new ProfileRoute('route.' . $sequence, '/path', null, null),
            ),
            metrics: new ProfileMetrics(1.0, 1024, 0, 0.0, null),
            environmentId: str_repeat('a', 64),
            recordLocation: new ProfileRecordLocation('0000000001', $sequence * 100, 10),
        );
    }

    /**
     * Returns summary identifiers in their current order
     *
     * @param list<ProfileSummary> $summaries
     * @return list<string>
     */
    private function ids(array $summaries): array
    {
        return array_map(
            static fn(ProfileSummary $summary): string => $summary->getId(),
            $summaries,
        );
    }
}
