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
