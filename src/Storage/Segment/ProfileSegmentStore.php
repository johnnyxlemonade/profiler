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

namespace Lemonade\Profiler\Storage\Segment;

use Lemonade\Framework\Filesystem\Contract\DirectoryManagerInterface;
use Lemonade\Framework\Filesystem\Contract\FileManagerInterface;
use RuntimeException;
use Throwable;

/**
 * Appends complete profiles to bounded LDJSON segments and removes unused segments
 */
final readonly class ProfileSegmentStore
{
    /**
     * Maximum encoded size of one profile LDJSON segment
     */
    public const int STORAGE_SEGMENT_MAX_BYTES = 10 * 1024 * 1024;

    /**
     * Maximum number of retained profile LDJSON segments
     */
    public const int STORAGE_SEGMENT_MAX_FILES = 10;

    /**
     * Creates the private segmented profile store
     */
    public function __construct(
        private string $directory,
        private int $maxProfileBytes,
        private DirectoryManagerInterface $directories,
        private FileManagerInterface $files,
        private int $maxSegmentBytes = self::STORAGE_SEGMENT_MAX_BYTES,
        private int $maxSegments = self::STORAGE_SEGMENT_MAX_FILES,
    ) {
        if ($maxProfileBytes < 1 || $maxSegmentBytes < 2 || $maxSegments < 1) {
            throw new RuntimeException('Invalid profiler segment limits.');
        }
    }

    /**
     * Creates and restricts the private segment directory
     */
    public function prepare(): void
    {
        if (is_link($this->directory)) {
            throw new RuntimeException('Profiler segments must use a private local directory.');
        }

        $this->directories->create($this->directory, 0700);
        if (!chmod($this->directory, 0700)) {
            throw new RuntimeException('Profiler segment permissions could not be restricted.');
        }
    }

    /**
     * Appends one complete JSON profile and returns its exact record location
     */
    public function append(string $json): ProfileRecordLocation
    {
        $length = strlen($json);
        if ($length < 1 || $length > $this->maxRecordBytes() || str_contains($json, "\n")) {
            throw new RuntimeException('Profile cannot be stored as one bounded LDJSON record.');
        }

        $segments = $this->segments();
        $segment = $segments === [] ? self::formatSegment(1) : array_key_last($segments);
        $file = $this->filename($segment);
        $offset = isset($segments[$segment]) ? $this->files->size($file) : 0;

        if ($offset > 0 && !$this->endsWithNewline($file)) {
            $this->appendBytes($file, "\n");
            ++$offset;
        }

        if ($offset + $length + 1 > $this->maxSegmentBytes) {
            $segment = $this->nextSegment($segment);
            $file = $this->filename($segment);
            $offset = 0;
        }

        $location = new ProfileRecordLocation($segment, $offset, $length);
        $this->appendBytes($file, $json . "\n");

        return $location;
    }

    /**
     * Returns segment identifiers eligible for the current bounded history
     *
     * @return list<string>
     */
    public function getRetainableSegments(): array
    {
        return array_slice(array_keys($this->segments()), -$this->maxSegments);
    }

    /**
     * Reports whether a record fits an existing retained segment
     *
     * @param list<string> $retainableSegments
     */
    public function contains(ProfileRecordLocation $location, array $retainableSegments): bool
    {
        if (!in_array($location->getSegment(), $retainableSegments, true)
            || $location->getLength() > $this->maxRecordBytes()) {
            return false;
        }

        $file = $this->filename($location->getSegment());
        if (!self::isRegularFile($file)) {
            return false;
        }

        $recordEnd = $location->getOffset() + $location->getLength();

        return $recordEnd < $this->files->size($file)
            && $recordEnd < $this->maxSegmentBytes;
    }

    /**
     * Reads one exact JSON record without parsing unrelated profiles
     */
    public function read(ProfileRecordLocation $location): ?string
    {
        $retainableSegments = $this->getRetainableSegments();
        if (!$this->contains($location, $retainableSegments)) {
            return null;
        }

        $record = $this->readBytes(
            $this->filename($location->getSegment()),
            $location->getOffset(),
            $location->getLength() + 1,
        );
        if ($record === null || !str_ends_with($record, "\n")) {
            return null;
        }

        return substr($record, 0, -1);
    }

    /**
     * Deletes whole profile segments absent from the retained history
     *
     * @param list<ProfileRecordLocation> $locations
     */
    public function prune(array $locations): void
    {
        $retained = [];
        foreach ($locations as $location) {
            $retained[$location->getSegment()] = true;
        }

        foreach ($this->segments() as $segment => $file) {
            if (!isset($retained[$segment])) {
                $this->directories->delete($file);
            }
        }
    }

    /**
     * Returns validated segments ordered by their monotonic identifier
     *
     * @return array<string, string>
     */
    private function segments(): array
    {
        $segments = [];
        foreach ($this->directories->find('*.ldjson', $this->directory) as $file) {
            $segment = pathinfo($file, PATHINFO_FILENAME);
            if (preg_match('/^[0-9]{10}$/D', $segment) !== 1) {
                continue;
            }

            if (!self::isRegularFile($file)) {
                throw new RuntimeException('Profiler segment must be a regular file.');
            }

            if ($this->files->size($file) > $this->maxSegmentBytes) {
                throw new RuntimeException('Profiler segment exceeds storage limits.');
            }

            $segments[$segment] = $file;
        }

        ksort($segments, SORT_STRING);

        return $segments;
    }

    /**
     * Reports whether a segment ends on an LDJSON record boundary
     */
    private function endsWithNewline(string $file): bool
    {
        $size = $this->files->size($file);

        return $size > 0 && $this->readBytes($file, $size - 1, 1) === "\n";
    }

    /**
     * Appends bytes while the caller holds the shared profiler lock
     */
    private function appendBytes(string $file, string $contents): void
    {
        if (is_link($file)) {
            throw new RuntimeException('Profiler segment must be a regular file.');
        }

        try {
            $written = @file_put_contents($file, $contents, FILE_APPEND | LOCK_EX);
        } catch (Throwable $exception) {
            throw new RuntimeException('Profiler segment could not be appended.', previous: $exception);
        }

        if ($written !== strlen($contents) || !@chmod($file, 0600)) {
            throw new RuntimeException('Profiler segment could not be appended.');
        }
    }

    /**
     * Reads one exact byte range from a local segment
     */
    private function readBytes(string $file, int $offset, int $length): ?string
    {
        if ($offset < 0 || $length < 1) {
            return null;
        }

        try {
            $handle = @fopen($file, 'rb');
        } catch (Throwable) {
            return null;
        }

        if ($handle === false) {
            return null;
        }

        try {
            if (@fseek($handle, $offset) !== 0) {
                return null;
            }

            $contents = '';
            while (strlen($contents) < $length) {
                $remaining = $length - strlen($contents);
                if ($remaining < 1) {
                    break;
                }

                $chunk = @fread($handle, min(8192, $remaining));
                if ($chunk === false || $chunk === '') {
                    return null;
                }

                $contents .= $chunk;
            }

            return $contents;
        } catch (Throwable) {
            return null;
        } finally {
            @fclose($handle);
        }
    }

    /**
     * Returns the effective profile size allowed by both configured boundaries
     */
    private function maxRecordBytes(): int
    {
        return min($this->maxProfileBytes, $this->maxSegmentBytes - 1);
    }

    /**
     * Returns the next monotonic segment identifier
     */
    private function nextSegment(string $segment): string
    {
        $number = (int) $segment;
        if ($number >= 9999999999) {
            throw new RuntimeException('Profiler segment identifier space is exhausted.');
        }

        return self::formatSegment($number + 1);
    }

    /**
     * Formats one segment sequence as a stable filename identifier
     */
    private static function formatSegment(int $number): string
    {
        return str_pad((string) $number, 10, '0', STR_PAD_LEFT);
    }

    /**
     * Maps a segment identifier to its LDJSON file
     */
    private function filename(string $segment): string
    {
        return $this->directory . '/' . $segment . '.ldjson';
    }

    /**
     * Reports whether a path is a regular non-symlink file
     */
    private static function isRegularFile(string $file): bool
    {
        return !is_link($file) && is_file($file);
    }
}
