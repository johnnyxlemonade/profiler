<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture;

/**
 * Carries one measured framework checkpoint
 */
final readonly class CapturedMark
{
    /**
     * Creates a captured framework checkpoint
     */
    public function __construct(
        private string $name,
        private float $elapsedMs,
    ) {}

    /**
     * Returns the stable checkpoint name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns elapsed request time at the checkpoint
     */
    public function getElapsedMs(): float
    {
        return $this->elapsedMs;
    }
}
