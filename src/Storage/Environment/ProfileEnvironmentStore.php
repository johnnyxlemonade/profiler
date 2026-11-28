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

namespace Lemonade\Profiler\Storage\Environment;

use Lemonade\Framework\Filesystem\Contract\DirectoryManagerInterface;
use Lemonade\Framework\Filesystem\Contract\FileManagerInterface;
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Storage\Serialization\ProfileEnvironmentStorageCodec;
use RuntimeException;

/**
 * Publishes and reads immutable content-addressed environment snapshots
 */
final readonly class ProfileEnvironmentStore
{
    /**
     * Creates the shared environment snapshot store
     */
    public function __construct(
        private string $directory,
        private int $maxSnapshotBytes,
        private DirectoryManagerInterface $directories,
        private FileManagerInterface $files,
    ) {
        if ($maxSnapshotBytes < 1) {
            throw new RuntimeException('Invalid profiler environment storage limit.');
        }
    }

    /**
     * Creates and restricts the private environment directory
     */
    public function prepare(): void
    {
        if (is_link($this->directory)) {
            throw new RuntimeException('Profiler environment snapshots must use a private local directory.');
        }

        $this->directories->create($this->directory, 0700);
        if (!chmod($this->directory, 0700)) {
            throw new RuntimeException('Profiler environment permissions could not be restricted.');
        }
    }

    /**
     * Publishes one immutable environment snapshot and returns its content identifier
     */
    public function publish(CapturedEnvironment $environment): string
    {
        $json = ProfileEnvironmentStorageCodec::encode($environment);
        if (strlen($json) > $this->maxSnapshotBytes) {
            throw new RuntimeException('Profile environment exceeds storage limits.');
        }

        $id = hash('sha256', $json);
        $file = $this->filename($id);

        if (is_link($file)) {
            throw new RuntimeException('Profiler environment snapshot must be a regular file.');
        }

        if (is_file($file)) {
            if ($this->files->size($file) > $this->maxSnapshotBytes
                || hash('sha256', $this->files->read($file)) !== $id) {
                throw new RuntimeException('Profiler environment snapshot does not match its content identifier.');
            }

            return $id;
        }

        $this->directories->write($file, $json, 0600);

        return $id;
    }

    /**
     * Returns one verified environment snapshot when it is still available
     */
    public function find(string $id): ?CapturedEnvironment
    {
        if (!$this->contains($id)) {
            return null;
        }

        $file = $this->filename($id);
        if ($this->files->size($file) > $this->maxSnapshotBytes) {
            return null;
        }

        $json = $this->files->read($file);
        if (hash('sha256', $json) !== $id) {
            return null;
        }

        return ProfileEnvironmentStorageCodec::decode($json);
    }

    /**
     * Reports whether one environment identifier references a regular snapshot file
     */
    public function contains(string $id): bool
    {
        return self::isValidId($id) && self::isRegularFile($this->filename($id));
    }

    /**
     * Deletes snapshots absent from the retained profile history
     *
     * @param list<string> $retainedIds
     */
    public function prune(array $retainedIds): void
    {
        $retained = array_fill_keys($retainedIds, true);

        foreach ($this->directories->find('*.json', $this->directory) as $file) {
            $id = pathinfo($file, PATHINFO_FILENAME);
            if (self::isValidId($id) && self::isRegularFile($file) && !isset($retained[$id])) {
                $this->directories->delete($file);
            }
        }
    }

    /**
     * Maps an environment content identifier to its JSON snapshot
     */
    private function filename(string $id): string
    {
        return $this->directory . '/' . $id . '.json';
    }

    /**
     * Accepts only a SHA-256 environment content identifier
     */
    private static function isValidId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $id) === 1;
    }

    /**
     * Reports whether a path is a regular non-symlink file
     */
    private static function isRegularFile(string $file): bool
    {
        return !is_link($file) && is_file($file);
    }
}
