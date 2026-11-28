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

namespace Lemonade\Profiler\Capture\Query;

/**
 * Carries one captured query with diagnostic bindings and its relevant source
 */
final readonly class CapturedQuery
{
    /**
     * Creates a captured query
     *
     * @param list<CapturedBinding> $bindings
     */
    public function __construct(
        private int $order,
        private ?string $sql,
        private float $elapsedMs,
        private bool $slow,
        private ?string $fingerprint,
        private array $bindings,
        private ?CapturedQueryFrame $source,
    ) {}

    /**
     * Returns the capture order within the request
     */
    public function getOrder(): int
    {
        return $this->order;
    }

    /**
     * Returns the exact retained SQL text
     */
    public function getSql(): ?string
    {
        return $this->sql;
    }

    /**
     * Returns the measured execution duration in milliseconds
     */
    public function getElapsedMs(): float
    {
        return $this->elapsedMs;
    }

    /**
     * Reports whether the query crossed the configured slow threshold
     */
    public function isSlow(): bool
    {
        return $this->slow;
    }

    /**
     * Returns the normalized grouping fingerprint
     */
    public function getFingerprint(): ?string
    {
        return $this->fingerprint;
    }

    /**
     * Returns captured bindings in execution order
     *
     * @return list<CapturedBinding>
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }

    /**
     * Returns the first relevant query caller
     */
    public function getSource(): ?CapturedQueryFrame
    {
        return $this->source;
    }
}
