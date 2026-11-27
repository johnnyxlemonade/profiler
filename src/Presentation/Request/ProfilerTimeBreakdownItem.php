<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Presentation\Request;

/**
 * Describes one non-overlapping portion of measured request time
 */
final readonly class ProfilerTimeBreakdownItem
{
    /**
     * Creates a measured request-time portion
     */
    public function __construct(
        private string $phase,
        private float $duration,
        private float $percent,
    ) {}

    /**
     * Returns the contributing timeline phase
     */
    public function getPhase(): string
    {
        return $this->phase;
    }

    /**
     * Returns the exclusive duration in milliseconds
     */
    public function getDuration(): float
    {
        return $this->duration;
    }

    /**
     * Returns the share of total request duration
     */
    public function getPercent(): float
    {
        return $this->percent;
    }
}
