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

namespace Lemonade\Profiler\Storage;

use Generator;
use Lemonade\Framework\Filesystem\Contract\LockManagerInterface;
use Lemonade\Profiler\History\ProfileHistoryPage;
use Lemonade\Profiler\History\ProfileHistoryPaginator;
use Lemonade\Profiler\History\ProfileHistoryQuery;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\Environment\ProfileEnvironmentStore;
use Lemonade\Profiler\Storage\History\ProfileHistoryManifest;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;
use Lemonade\Profiler\Storage\Segment\ProfileSegmentStore;
use Lemonade\Profiler\Storage\Serialization\ProfileStorageCodec;
use Lemonade\Profiler\Storage\Serialization\ProfileSummaryStorageCodec;
use RuntimeException;

/**
 * Coordinates bounded profile history under one shared local lock
 */
final readonly class ProfileStore
{
    /**
     * Creates the profile storage facade from focused persistence collaborators
     */
    public function __construct(
        private ProfilerConfig $config,
        private LockManagerInterface $locks,
        private ProfileStorageDirectory $storageDirectory,
        private ProfileSegmentStore $profileSegments,
        private ProfileEnvironmentStore $environmentStore,
        private ProfileHistoryManifest $historyManifest,
        private ProfileHistoryPaginator $historyPaginator,
    ) {}

    /**
     * Saves one profile and commits its bounded history summary last
     */
    public function save(Profile $profile): void
    {
        $profileJson = ProfileStorageCodec::encode($profile);
        if (strlen($profileJson) > $this->config->maxProfileBytes()) {
            throw new RuntimeException('Profile exceeds storage limits.');
        }

        $this->prepareStorage();

        $this->locks->lock($this->storageDirectory->getLockFilename(), function () use ($profile, $profileJson): void {
            $environmentId = $this->environmentStore->publish($profile->getDiagnostics()->getEnvironment());
            $recordLocation = $this->profileSegments->append($profileJson);
            $summary = ProfileSummary::fromProfile($profile, $environmentId, $recordLocation);
            $summaries = $this->historyManifest->read();
            $summaries[] = $summary;

            $this->commitSummaries($summaries);
        });
    }

    /**
     * Returns one retained complete profile without loading unrelated details
     */
    public function find(string $id): ?Profile
    {
        if (!self::isValidProfileId($id)) {
            return null;
        }

        $this->prepareStorage();

        return $this->locks->lock($this->storageDirectory->getLockFilename(), function () use ($id): ?Profile {
            $summaries = $this->commitSummaries($this->historyManifest->read());
            foreach ($summaries as $summary) {
                if ($summary->getId() !== $id) {
                    continue;
                }

                $profile = $this->readProfile($summary);
                if ($profile !== null) {
                    return $profile;
                }

                $this->commitSummaries(array_values(array_filter(
                    $summaries,
                    static fn(ProfileSummary $candidate): bool => $candidate->getId() !== $id,
                )));

                return null;
            }

            return null;
        });
    }

    /**
     * Lists retained lightweight summaries newest first
     *
     * @return list<ProfileSummary>
     */
    public function history(): array
    {
        $this->prepareStorage();

        return $this->locks->lock(
            $this->storageDirectory->getLockFilename(),
            fn(): array => $this->commitSummaries($this->historyManifest->read()),
        );
    }

    /**
     * Streams one anchored cursor page without loading the complete manifest
     */
    public function historyPage(ProfileHistoryQuery $query): ProfileHistoryPage
    {
        $this->prepareStorage();

        return $this->locks->lock(
            $this->storageDirectory->getLockFilename(),
            fn(): ProfileHistoryPage => $this->historyPaginator->paginate(
                summaries: $this->retainedSummaries(),
                query: $query,
                nowMilliseconds: (int) (microtime(true) * 1000),
            ),
        );
    }

    /**
     * Yields summaries that still reference complete retained storage
     *
     * @return Generator<int, ProfileSummary>
     */
    private function retainedSummaries(): Generator
    {
        $oldestCreatedAt = (int) ((microtime(true) - $this->config->retentionSeconds()) * 1000000);
        $retainableSegments = $this->profileSegments->getRetainableSegments();

        foreach ($this->historyManifest->stream() as $summary) {
            if ($this->isRetainedSummary($summary, $oldestCreatedAt, $retainableSegments)) {
                yield $summary;
            }
        }
    }

    /**
     * Reports whether one manifest summary still references available storage
     *
     * @param list<string> $retainableSegments
     */
    private function isRetainedSummary(
        ProfileSummary $summary,
        int $oldestCreatedAt,
        array $retainableSegments,
    ): bool {
        return $summary->getCreatedAt() >= $oldestCreatedAt
            && $this->profileSegments->contains($summary->getRecordLocation(), $retainableSegments)
            && $this->environmentStore->contains($summary->getEnvironmentId());
    }

    /**
     * Filters summaries and atomically publishes all retained storage references
     *
     * @param list<ProfileSummary> $summaries
     * @return list<ProfileSummary>
     */
    private function commitSummaries(array $summaries): array
    {
        $oldestCreatedAt = (int) ((microtime(true) - $this->config->retentionSeconds()) * 1000000);

        usort(
            $summaries,
            static function (ProfileSummary $left, ProfileSummary $right): int {
                $createdAt = $right->getCreatedAt() <=> $left->getCreatedAt();

                return $createdAt !== 0 ? $createdAt : strcmp($right->getId(), $left->getId());
            },
        );

        $retained = [];
        $retainedIds = [];
        $retainableSegments = $this->profileSegments->getRetainableSegments();
        foreach ($summaries as $summary) {
            if (!$this->isRetainedSummary($summary, $oldestCreatedAt, $retainableSegments)
                || isset($retainedIds[$summary->getId()])) {
                continue;
            }

            $retained[] = $summary;
            $retainedIds[$summary->getId()] = true;

            if (count($retained) >= $this->config->maxProfiles()) {
                break;
            }
        }

        $this->historyManifest->write($retained);
        $this->profileSegments->prune(array_map(
            static fn(ProfileSummary $summary): ProfileRecordLocation => $summary->getRecordLocation(),
            $retained,
        ));
        $this->environmentStore->prune(array_map(
            static fn(ProfileSummary $summary): string => $summary->getEnvironmentId(),
            $retained,
        ));

        return $retained;
    }

    /**
     * Reads one profile and verifies it against its retained history summary
     */
    private function readProfile(ProfileSummary $summary): ?Profile
    {
        $environment = $this->environmentStore->find($summary->getEnvironmentId());
        if ($environment === null) {
            return null;
        }

        $profileJson = $this->profileSegments->read($summary->getRecordLocation());
        if ($profileJson === null) {
            return null;
        }

        $profile = ProfileStorageCodec::decode($profileJson, $environment);
        if ($profile === null) {
            return null;
        }

        $storedSummary = ProfileSummary::fromProfile(
            $profile,
            $summary->getEnvironmentId(),
            $summary->getRecordLocation(),
        );

        return ProfileSummaryStorageCodec::toArray($storedSummary) === ProfileSummaryStorageCodec::toArray($summary)
            ? $profile
            : null;
    }

    /**
     * Prepares every private storage area before acquiring the shared lock
     */
    private function prepareStorage(): void
    {
        $this->storageDirectory->prepare();
        $this->profileSegments->prepare();
        $this->environmentStore->prepare();
    }

    /**
     * Accepts only a generated 32-character hexadecimal profile identifier
     */
    private static function isValidProfileId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $id) === 1;
    }
}
