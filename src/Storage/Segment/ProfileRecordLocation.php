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

use InvalidArgumentException;

/**
 * Identifies one complete profile record inside an LDJSON segment
 */
final readonly class ProfileRecordLocation
{
    /**
     * Creates one validated segment record location
     */
    public function __construct(
        private string $segment,
        private int $offset,
        private int $length,
    ) {
        if (preg_match('/^[0-9]{10}$/D', $segment) !== 1 || $offset < 0 || $length < 1) {
            throw new InvalidArgumentException('Invalid profiler record location.');
        }
    }

    /**
     * Returns the profile segment identifier without its extension
     */
    public function getSegment(): string
    {
        return $this->segment;
    }

    /**
     * Returns the byte offset of the JSON record
     */
    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * Returns the JSON record length without its newline delimiter
     */
    public function getLength(): int
    {
        return $this->length;
    }
}
