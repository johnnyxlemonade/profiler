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

namespace Lemonade\Profiler\Storage\History;

use Generator;
use Lemonade\Framework\Filesystem\Contract\DirectoryManagerInterface;
use Lemonade\Framework\Filesystem\Contract\FileManagerInterface;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Storage\Serialization\ProfileSummaryStorageCodec;
use RuntimeException;
use Throwable;

/**
 * Reads and atomically publishes the bounded LDJSON profile history manifest
 */
final readonly class ProfileHistoryManifest
{
    /**
     * Maximum encoded size of one bounded history summary line
     */
    private const int STORAGE_SUMMARY_MAX_BYTES = 16384;

    /**
     * Creates a bounded history manifest at the configured private path
     */
    public function __construct(
        private string $filename,
        private int $maxSummaries,
        private DirectoryManagerInterface $directories,
        private FileManagerInterface $files,
    ) {
        if ($maxSummaries < 1) {
            throw new RuntimeException('Invalid profiler history limit.');
        }
    }

    /**
     * Reads valid current summary records without loading profile details
     *
     * @return list<ProfileSummary>
     */
    public function read(): array
    {
        if (!is_file($this->filename)) {
            return [];
        }

        $this->assertReadable();

        $summaries = [];
        foreach (explode("\n", $this->files->read($this->filename)) as $line) {
            if ($line === '' || strlen($line) > self::STORAGE_SUMMARY_MAX_BYTES) {
                continue;
            }

            $summary = ProfileSummaryStorageCodec::decode($line);
            if ($summary !== null) {
                $summaries[] = $summary;
            }
        }

        return $summaries;
    }

    /**
     * Yields valid summary records one line at a time
     *
     * @return Generator<int, ProfileSummary>
     */
    public function stream(): Generator
    {
        if (!is_file($this->filename)) {
            return;
        }

        $this->assertReadable();

        try {
            $handle = @fopen($this->filename, 'rb');
        } catch (Throwable $exception) {
            throw new RuntimeException('Profiler history could not be opened.', previous: $exception);
        }

        if ($handle === false) {
            throw new RuntimeException('Profiler history could not be opened.');
        }

        try {
            while (($line = @fgets($handle, self::STORAGE_SUMMARY_MAX_BYTES + 2)) !== false) {
                if (!str_ends_with($line, "\n") && !feof($handle)) {
                    while (($remainder = @fgets($handle, self::STORAGE_SUMMARY_MAX_BYTES + 2)) !== false
                        && !str_ends_with($remainder, "\n")) {
                    }

                    continue;
                }

                $summary = ProfileSummaryStorageCodec::decode(rtrim($line, "\r\n"));
                if ($summary !== null) {
                    yield $summary;
                }
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('Profiler history could not be read.', previous: $exception);
        } finally {
            @fclose($handle);
        }
    }

    /**
     * Atomically writes one complete bounded summary manifest
     *
     * @param list<ProfileSummary> $summaries
     */
    public function write(array $summaries): void
    {
        if (count($summaries) > $this->maxSummaries) {
            throw new RuntimeException('Profiler history exceeds storage limits.');
        }

        $lines = [];
        foreach ($summaries as $summary) {
            $line = ProfileSummaryStorageCodec::encode($summary);
            if (strlen($line) > self::STORAGE_SUMMARY_MAX_BYTES) {
                throw new RuntimeException('Profile summary exceeds storage limits.');
            }

            $lines[] = $line;
        }

        $contents = $lines === [] ? '' : implode("\n", $lines) . "\n";
        $this->directories->write($this->filename, $contents, 0600);
    }

    /**
     * Rejects symlinked or oversized history manifests
     */
    private function assertReadable(): void
    {
        if (is_link($this->filename)
            || $this->files->size($this->filename) > $this->maxSummaries * (self::STORAGE_SUMMARY_MAX_BYTES + 1)) {
            throw new RuntimeException('Profiler history exceeds storage limits.');
        }
    }
}
