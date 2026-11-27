<?php

declare(strict_types=1);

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
