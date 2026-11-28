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

namespace Lemonade\Profiler\Capture\Metadata;

/**
 * Exposes captured metadata objects for shared storage and presentation
 */
interface CapturedMetadataSectionInterface
{
    /**
     * Returns captured named values in display order
     *
     * @return list<CapturedMetadataValue>
     */
    public function getValues(): array;

    /**
     * Returns package or extension entries in display order
     *
     * @return list<CapturedMetadataEntry>
     */
    public function getEntries(): array;
}
