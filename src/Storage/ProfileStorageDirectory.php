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

use Lemonade\Framework\Filesystem\Contract\DirectoryManagerInterface;
use RuntimeException;

/**
 * Defines and secures the private directory layout used by profiler storage
 */
final readonly class ProfileStorageDirectory
{
    /**
     * Current line-delimited history manifest filename
     */
    private const string STORAGE_HISTORY_FILENAME = 'history.ldjson';

    /**
     * Directory containing complete profile segments
     */
    private const string STORAGE_PROFILE_DIRECTORY = 'profiles';

    /**
     * Directory containing content-addressed environment snapshots
     */
    private const string STORAGE_ENVIRONMENT_DIRECTORY = 'environments';

    /**
     * Creates a private storage layout outside the public document root
     */
    public function __construct(
        private string $directory,
        private string $publicRoot,
        private DirectoryManagerInterface $directories,
    ) {}

    /**
     * Creates the root directory and enforces its security boundary
     */
    public function prepare(): void
    {
        if (is_link($this->directory)
            || is_link($this->getLockFilename())
            || is_link($this->getHistoryFilename())
            || is_link($this->getEnvironmentDirectory())) {
            throw new RuntimeException('Profiler storage must be a private local directory.');
        }

        $this->directories->create($this->directory, 0700);

        $resolved = realpath($this->directory);
        $public = realpath($this->publicRoot);

        if ($resolved === false || $public === false || self::isInsidePublicRoot($resolved, $public)) {
            throw new RuntimeException('Profiler storage must be outside the public root.');
        }

        if (!chmod($this->directory, 0700)) {
            throw new RuntimeException('Profiler storage permissions could not be restricted.');
        }
    }

    /**
     * Returns the shared storage lock path
     */
    public function getLockFilename(): string
    {
        return $this->directory . '/.lock';
    }

    /**
     * Returns the current LDJSON history manifest path
     */
    public function getHistoryFilename(): string
    {
        return $this->directory . '/' . self::STORAGE_HISTORY_FILENAME;
    }

    /**
     * Returns the directory containing complete profile segments
     */
    public function getProfileDirectory(): string
    {
        return $this->directory . '/' . self::STORAGE_PROFILE_DIRECTORY;
    }

    /**
     * Returns the directory containing shared environment snapshots
     */
    public function getEnvironmentDirectory(): string
    {
        return $this->directory . '/' . self::STORAGE_ENVIRONMENT_DIRECTORY;
    }

    /**
     * Reports whether resolved storage overlaps the resolved public root
     */
    private static function isInsidePublicRoot(string $storage, string $publicRoot): bool
    {
        return $storage === $publicRoot
            || str_starts_with($storage, $publicRoot . DIRECTORY_SEPARATOR);
    }
}
