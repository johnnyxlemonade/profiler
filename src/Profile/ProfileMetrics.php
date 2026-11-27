<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Profile;

/**
 * Carries authoritative request and database measurements for one profile
 */
final readonly class ProfileMetrics
{
    /**
     * Creates measured request and SQL totals
     */
    public function __construct(
        private float $durationMs,
        private int $peakBytes,
        private int $sqlCount,
        private float $sqlMs,
        private ?float $connectionMs,
    ) {}

    /**
     * Returns the measured request duration
     */
    public function getDurationMs(): float
    {
        return $this->durationMs;
    }

    /**
     * Returns the recorded PHP peak memory
     */
    public function getPeakBytes(): int
    {
        return $this->peakBytes;
    }

    /**
     * Returns the authoritative SQL query count
     */
    public function getSqlCount(): int
    {
        return $this->sqlCount;
    }

    /**
     * Returns the authoritative SQL duration
     */
    public function getSqlMs(): float
    {
        return $this->sqlMs;
    }

    /**
     * Returns connection setup duration when measured
     */
    public function getConnectionMs(): ?float
    {
        return $this->connectionMs;
    }
}
