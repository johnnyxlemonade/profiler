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

namespace Lemonade\Profiler;

use Lemonade\Profiler\Capture\CapturedMark;
use Lemonade\Profiler\Capture\CapturedRendering;
use Lemonade\Profiler\Capture\Metadata\CapturedDiagnostics;
use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Profile\ProfileDetails;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;

/**
 * Holds one immutable request snapshot for storage and presentation
 */
final readonly class Profile
{
    /**
     * Creates a profile from its request measurements and diagnostic details
     */
    public function __construct(
        private ProfileRequest $request,
        private ProfileMetrics $metrics,
        private ProfileDetails $details,
    ) {}

    /**
     * Returns captured request identity and routing metadata
     */
    public function getRequest(): ProfileRequest
    {
        return $this->request;
    }

    /**
     * Returns authoritative request and SQL measurements
     */
    public function getMetrics(): ProfileMetrics
    {
        return $this->metrics;
    }

    /**
     * Returns bounded diagnostic collections
     */
    public function getDetails(): ProfileDetails
    {
        return $this->details;
    }

    /**
     * Returns the generated identifier used for private storage and detail URLs
     */
    public function getId(): string
    {
        return $this->request->getId();
    }

    /**
     * Returns the capture timestamp in Unix microseconds for retention ordering
     */
    public function getCreatedAt(): int
    {
        return $this->request->getCreatedAt();
    }

    /**
     * Returns the request method
     */
    public function getMethod(): string
    {
        return $this->request->getMethod();
    }

    /**
     * Returns the response status when available
     */
    public function getStatus(): ?int
    {
        return $this->request->getStatus();
    }

    /**
     * Returns the matched route name when available
     */
    public function getRoute(): ?string
    {
        return $this->request->getRoute()->getName();
    }

    /**
     * Returns the matched route path when available
     */
    public function getPath(): ?string
    {
        return $this->request->getRoute()->getPath();
    }

    /**
     * Returns the matched controller when available
     */
    public function getController(): ?string
    {
        return $this->request->getRoute()->getController();
    }

    /**
     * Returns the matched action when available
     */
    public function getAction(): ?string
    {
        return $this->request->getRoute()->getAction();
    }

    /**
     * Returns the measured request duration
     */
    public function getDurationMs(): float
    {
        return $this->metrics->getDurationMs();
    }

    /**
     * Returns the recorded PHP peak memory
     */
    public function getPeakBytes(): int
    {
        return $this->metrics->getPeakBytes();
    }

    /**
     * Returns the authoritative SQL query count
     */
    public function getSqlCount(): int
    {
        return $this->metrics->getSqlCount();
    }

    /**
     * Returns the authoritative SQL duration
     */
    public function getSqlMs(): float
    {
        return $this->metrics->getSqlMs();
    }

    /**
     * Returns connection setup duration when measured
     */
    public function getConnectionMs(): ?float
    {
        return $this->metrics->getConnectionMs();
    }

    /**
     * Returns captured query objects in execution order
     *
     * @return list<CapturedQuery>
     */
    public function getQueries(): array
    {
        return $this->details->getQueries();
    }

    /**
     * Returns captured rendering intervals in invocation order
     *
     * @return list<CapturedRendering>
     */
    public function getRenderings(): array
    {
        return $this->details->getRenderings();
    }

    /**
     * Returns measured framework checkpoints in capture order
     *
     * @return list<CapturedMark>
     */
    public function getMarks(): array
    {
        return $this->details->getMarks();
    }

    /**
     * Returns the concrete runtime metadata sections
     */
    public function getDiagnostics(): CapturedDiagnostics
    {
        return $this->details->getDiagnostics();
    }
}
