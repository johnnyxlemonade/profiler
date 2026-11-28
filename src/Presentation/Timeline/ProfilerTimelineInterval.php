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

namespace Lemonade\Profiler\Presentation\Timeline;

/**
 * Describes one measured request timeline interval
 */
final readonly class ProfilerTimelineInterval
{
    /**
     * Creates a measured request timeline interval
     */
    public function __construct(
        private string $phase,
        private float $start,
        private ?float $duration,
        private ?string $template,
        private string $labelKey,
    ) {}

    /**
     * Returns the stable timeline phase
     */
    public function getPhase(): string
    {
        return $this->phase;
    }

    /**
     * Returns the interval start in milliseconds
     */
    public function getStart(): float
    {
        return $this->start;
    }

    /**
     * Returns the measured duration when its end was observed
     */
    public function getDuration(): ?float
    {
        return $this->duration;
    }

    /**
     * Returns the rendered template for rendering intervals
     */
    public function getTemplate(): ?string
    {
        return $this->template;
    }

    /**
     * Returns the translation key for the phase label
     */
    public function getLabelKey(): string
    {
        return $this->labelKey;
    }
}
