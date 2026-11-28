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

use Lemonade\Framework\Filesystem\Manager\DirectoryManager;
use Lemonade\Framework\Filesystem\Manager\FileManager;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Profile\ProfileRoute;
use Lemonade\Profiler\Storage\History\ProfileHistoryManifest;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Verifies bounded LDJSON history manifest persistence
 */
final class ProfileHistoryManifestTest extends TestCase
{
    /**
     * Preserves summary order for complete and streaming reads
     */
    public function testWritesAndReadsSummaryRecords(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-history-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $directories->create($directory, 0700);
        $manifest = new ProfileHistoryManifest(
            filename: $directory . '/history.ldjson',
            maxSummaries: 2,
            directories: $directories,
            files: new FileManager(),
        );
        $summaries = [$this->summary(2, 2000), $this->summary(1, 1000)];

        try {
            $manifest->write($summaries);

            self::assertSame($this->ids($summaries), $this->ids($manifest->read()));
            self::assertSame(
                $this->ids($summaries),
                $this->ids(iterator_to_array($manifest->stream(), false)),
            );
        } finally {
            $directories->delete($directory);
        }
    }

    /**
     * Rejects a manifest larger than its configured summary boundary
     */
    public function testRejectsTooManySummaries(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-history-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $directories->create($directory, 0700);
        $manifest = new ProfileHistoryManifest(
            filename: $directory . '/history.ldjson',
            maxSummaries: 1,
            directories: $directories,
            files: new FileManager(),
        );

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Profiler history exceeds storage limits.');

            $manifest->write([$this->summary(2, 2000), $this->summary(1, 1000)]);
        } finally {
            $directories->delete($directory);
        }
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
