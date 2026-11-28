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
use Lemonade\Profiler\Storage\Segment\ProfileSegmentStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProfileSegmentStoreTest extends TestCase
{
    public function testRecordsRotateAndOldSegmentsAreDeletedAsWholeFiles(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-segments-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $store = new ProfileSegmentStore(
            directory: $directory,
            maxProfileBytes: 8,
            directories: $directories,
            files: new FileManager(),
            maxSegmentBytes: 10,
            maxSegments: 2,
        );

        try {
            $store->prepare();
            $first = $store->append('{"id":1}');
            $second = $store->append('{"id":2}');
            $third = $store->append('{"id":3}');

            self::assertSame('0000000001', $first->getSegment());
            self::assertSame('0000000002', $second->getSegment());
            self::assertSame('0000000003', $third->getSegment());
            self::assertSame(['0000000002', '0000000003'], $store->getRetainableSegments());
            self::assertNull($store->read($first));
            self::assertSame('{"id":2}', $store->read($second));
            self::assertSame('{"id":3}', $store->read($third));

            $store->prune([$second, $third]);

            $segments = glob($directory . '/*.ldjson');
            self::assertIsArray($segments);
            self::assertSame([
                $directory . '/0000000002.ldjson',
                $directory . '/0000000003.ldjson',
            ], $segments);
        } finally {
            $directories->delete($directory);
        }
    }

    public function testAppendSealsAnInterruptedRecordBeforePublishingTheNextLine(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-segments-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $store = new ProfileSegmentStore(
            directory: $directory,
            maxProfileBytes: 16,
            directories: $directories,
            files: new FileManager(),
            maxSegmentBytes: 64,
            maxSegments: 2,
        );

        try {
            $store->prepare();
            file_put_contents($directory . '/0000000001.ldjson', '{interrupted');

            $location = $store->append('{"id":1}');

            self::assertSame(13, $location->getOffset());
            self::assertSame('{"id":1}', $store->read($location));
            self::assertSame("{interrupted\n{\"id\":1}\n", file_get_contents($directory . '/0000000001.ldjson'));
        } finally {
            $directories->delete($directory);
        }
    }

    public function testNamedSegmentSymlinkIsRejectedWithoutTouchingItsTarget(): void
    {
        $directory = sys_get_temp_dir() . '/lemonade-profiler-segments-' . bin2hex(random_bytes(8));
        $directories = new DirectoryManager();
        $outside = $directory . '-outside';
        $store = new ProfileSegmentStore(
            directory: $directory,
            maxProfileBytes: 16,
            directories: $directories,
            files: new FileManager(),
            maxSegmentBytes: 64,
            maxSegments: 2,
        );

        try {
            $store->prepare();
            file_put_contents($outside, 'private');
            symlink($outside, $directory . '/0000000001.ldjson');

            $this->expectException(RuntimeException::class);
            $store->append('{"id":1}');
        } finally {
            self::assertSame('private', file_get_contents($outside));
            $directories->delete($directory);
            $directories->delete($outside);
        }
    }
}
