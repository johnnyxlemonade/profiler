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
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Storage\Environment\ProfileEnvironmentStore;
use PHPUnit\Framework\TestCase;

/**
 * Verifies content-addressed environment snapshot persistence
 */
final class ProfileEnvironmentStoreTest extends TestCase
{
    /**
     * Reuses identical immutable snapshots and verifies their content on read
     */
    public function testPublishesAndReadsOneContentAddressedSnapshot(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-environments-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $store = new ProfileEnvironmentStore(
            directory: $directory,
            maxSnapshotBytes: 1024,
            directories: $directories,
            files: new FileManager(),
        );

        try {
            $store->prepare();
            $environment = new CapturedEnvironment(null, null);

            $firstId = $store->publish($environment);
            $secondId = $store->publish($environment);
            $files = glob($directory . '/*.json');

            self::assertSame($firstId, $secondId);
            self::assertNotNull($store->find($firstId));
            self::assertIsArray($files);
            self::assertCount(1, $files);
        } finally {
            $directories->delete($directory);
        }
    }

    /**
     * Rejects a snapshot whose bytes no longer match its content identifier
     */
    public function testRejectsTamperedSnapshot(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-environments-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $store = new ProfileEnvironmentStore(
            directory: $directory,
            maxSnapshotBytes: 1024,
            directories: $directories,
            files: new FileManager(),
        );

        try {
            $store->prepare();
            $id = $store->publish(new CapturedEnvironment(null, null));
            file_put_contents($directory . '/' . $id . '.json', '{"tampered":true}');

            self::assertNull($store->find($id));
        } finally {
            $directories->delete($directory);
        }
    }
}
