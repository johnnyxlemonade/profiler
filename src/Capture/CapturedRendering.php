<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture;

/**
 * Carries one measured template rendering interval
 */
final readonly class CapturedRendering
{
    /**
     * Creates a captured rendering interval
     */
    public function __construct(
        private int $order,
        private string $template,
        private float $startMs,
        private float $elapsedMs,
        private bool $completed,
    ) {}

    /**
     * Returns the rendering invocation order
     */
    public function getOrder(): int
    {
        return $this->order;
    }

    /**
     * Returns the rendered template name
     */
    public function getTemplate(): string
    {
        return $this->template;
    }

    /**
     * Returns the rendering start relative to request start
     */
    public function getStartMs(): float
    {
        return $this->startMs;
    }

    /**
     * Returns the inclusive rendering duration
     */
    public function getElapsedMs(): float
    {
        return $this->elapsedMs;
    }

    /**
     * Reports whether rendering completed successfully
     */
    public function isCompleted(): bool
    {
        return $this->completed;
    }
}
