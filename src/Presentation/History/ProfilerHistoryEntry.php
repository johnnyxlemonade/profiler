<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Presentation\History;

use Lemonade\Profiler\History\ProfileSummary;

/**
 * Prepares one retained summary for the history table
 */
final readonly class ProfilerHistoryEntry
{
    /**
     * Creates one history row relative to the slowest displayed request
     */
    public function __construct(
        private ProfileSummary $profile,
        private float $maximumDurationMs,
    ) {}

    /**
     * Returns the retained request summary
     */
    public function getProfile(): ProfileSummary
    {
        return $this->profile;
    }

    /**
     * Returns the request duration as a percentage of the displayed maximum
     */
    public function getDurationWidth(): float
    {
        return $this->maximumDurationMs > 0.0
            ? 100 * $this->profile->getDurationMs() / $this->maximumDurationMs
            : 0.0;
    }

    /**
     * Returns searchable route and controller text
     */
    public function getSearchText(): string
    {
        return trim(
            ($this->profile->getRoute() ?? '') . ' '
            . ($this->profile->getPath() ?? '') . ' '
            . ($this->profile->getController() ?? ''),
        );
    }
}
