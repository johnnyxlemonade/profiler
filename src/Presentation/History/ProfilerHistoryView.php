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

namespace Lemonade\Profiler\Presentation\History;

use Lemonade\Framework\Http\HttpStatus;
use Lemonade\Framework\Http\Request\HttpMethod;
use Lemonade\Profiler\History\ProfileHistoryCursor;
use Lemonade\Profiler\History\ProfileHistoryFilter;
use Lemonade\Profiler\History\ProfileHistoryPage;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Presentation\ProfilerTranslator;

/**
 * Provides the complete object contract consumed by the history template
 */
final readonly class ProfilerHistoryView
{
    /**
     * @var list<ProfilerHistoryEntry>
     */
    private array $entries;

    /**
     * @var list<ProfilerHttpStatusGroup>
     */
    private array $statusGroups;

    /**
     * Projects one cursor page into history rows and stable navigation URLs
     */
    public function __construct(
        private ProfileHistoryPage $page,
        private string $prefix,
        private ProfilerTranslator $translator,
    ) {
        $maximumDurationMs = 0.0;
        foreach ($page->getProfiles() as $profile) {
            $maximumDurationMs = max($maximumDurationMs, $profile->getDurationMs());
        }

        $this->entries = array_map(
            static fn(ProfileSummary $profile): ProfilerHistoryEntry => new ProfilerHistoryEntry(
                profile: $profile,
                maximumDurationMs: $maximumDurationMs,
            ),
            $page->getProfiles(),
        );
        $this->statusGroups = self::statusGroups($translator);
    }

    /**
     * Returns retained request rows ordered newest first
     *
     * @return list<ProfilerHistoryEntry>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    /**
     * Returns active server-side history filters
     */
    public function getFilter(): ProfileHistoryFilter
    {
        return $this->page->getFilter();
    }

    /**
     * Returns framework-owned HTTP statuses grouped by response class
     *
     * @return list<ProfilerHttpStatusGroup>
     */
    public function getStatusGroups(): array
    {
        return $this->statusGroups;
    }

    /**
     * Returns framework-owned HTTP methods available to the filter
     *
     * @return list<HttpMethod>
     */
    public function getMethods(): array
    {
        return HttpMethod::cases();
    }

    /**
     * Reports whether the anchored history contains any retained profile
     */
    public function hasHistory(): bool
    {
        return $this->page->getAnchor() !== null;
    }

    /**
     * Returns the adjacent newer page URL when available
     */
    public function getPreviousUrl(): ?string
    {
        return $this->navigationUrl('after', $this->page->getPreviousCursor());
    }

    /**
     * Returns the adjacent older page URL when available
     */
    public function getNextUrl(): ?string
    {
        return $this->navigationUrl('before', $this->page->getNextCursor());
    }

    /**
     * Returns the URL which clears filters and starts a fresh navigation snapshot
     */
    public function getClearUrl(): string
    {
        return $this->prefix . '?' . http_build_query(['lang' => $this->translator->locale()->value], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Builds one filter-preserving anchored cursor URL
     */
    private function navigationUrl(string $direction, ?ProfileHistoryCursor $cursor): ?string
    {
        $anchor = $this->page->getAnchor();
        if ($cursor === null || $anchor === null) {
            return null;
        }

        $filter = $this->page->getFilter();
        $query = [
            'lang' => $this->translator->locale()->value,
            'anchor' => $anchor->toString(),
            $direction => $cursor->toString(),
        ];

        if ($filter->getSearch() !== '') {
            $query['search'] = $filter->getSearch();
        }
        if ($filter->getStatus() !== null) {
            $query['status'] = $filter->getStatus()->value;
        }
        if ($filter->getMethod() !== null) {
            $query['method'] = $filter->getMethod()->value;
        }
        if ($filter->getPeriodMinutes() !== null) {
            $query['period'] = $filter->getPeriodMinutes();
        }

        return $this->prefix . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Builds localized groups from the framework HTTP status enum
     *
     * @return list<ProfilerHttpStatusGroup>
     */
    private static function statusGroups(ProfilerTranslator $translator): array
    {
        $groups = [];
        foreach ([2, 3, 4, 5] as $statusClass) {
            $statuses = array_values(array_filter(
                HttpStatus::cases(),
                static fn(HttpStatus $status): bool => intdiv($status->value, 100) === $statusClass,
            ));
            if ($statuses !== []) {
                $groups[] = new ProfilerHttpStatusGroup(
                    label: $translator->translate('history.status_group_' . $statusClass . 'xx'),
                    statuses: $statuses,
                );
            }
        }

        return $groups;
    }
}
