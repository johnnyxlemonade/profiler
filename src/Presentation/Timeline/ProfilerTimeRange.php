<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Presentation\Timeline;

/**
 * Carries one bounded time range used by exclusive duration calculation
 */
final readonly class ProfilerTimeRange
{
    /**
     * Creates a time range from its inclusive start and exclusive end
     */
    public function __construct(
        private float $start,
        private float $end,
    ) {}

    /**
     * Returns the non-negative range duration
     */
    public function getDuration(): float
    {
        return max(0.0, $this->end - $this->start);
    }

    /**
     * Removes an occupied range and returns the remaining portions
     *
     * @return list<ProfilerTimeRange>
     */
    public function without(self $occupied): array
    {
        if ($occupied->end <= $this->start || $occupied->start >= $this->end) {
            return [$this];
        }

        $remaining = [];
        if ($occupied->start > $this->start) {
            $remaining[] = new self($this->start, min($occupied->start, $this->end));
        }

        if ($occupied->end < $this->end) {
            $remaining[] = new self(max($occupied->end, $this->start), $this->end);
        }

        return $remaining;
    }
}
