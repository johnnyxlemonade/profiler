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

namespace Lemonade\Profiler\Capture;

/**
 * Tracks one mutable rendering interval until the request snapshot is frozen
 */
final class RenderingCapture
{
    private float $elapsedMs = 0.0;
    private bool $completed = false;

    /**
     * Starts one rendering interval with its stable capture metadata
     */
    public function __construct(
        private readonly int $order,
        private readonly string $template,
        private readonly float $startMs,
    ) {}

    /**
     * Finishes the interval with a bounded duration and completion state
     */
    public function finish(float $elapsedMs, bool $completed): void
    {
        $this->elapsedMs = max(0.0, $elapsedMs);
        $this->completed = $completed;
    }

    /**
     * Returns the interval start used to calculate elapsed time
     */
    public function getStartMs(): float
    {
        return $this->startMs;
    }

    /**
     * Freezes the current interval state for the immutable profile
     */
    public function snapshot(): CapturedRendering
    {
        return new CapturedRendering(
            order: $this->order,
            template: $this->template,
            startMs: $this->startMs,
            elapsedMs: $this->elapsedMs,
            completed: $this->completed,
        );
    }
}
