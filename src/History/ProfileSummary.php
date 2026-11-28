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

namespace Lemonade\Profiler\History;

use Lemonade\Profiler\Profile;
use Lemonade\Profiler\Profile\ProfileMetrics;
use Lemonade\Profiler\Profile\ProfileRequest;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;

/**
 * Carries bounded history data without loading one complete diagnostic profile
 */
final readonly class ProfileSummary
{
    /**
     * Creates a retained history entry and its environment reference
     */
    public function __construct(
        private ProfileRequest $request,
        private ProfileMetrics $metrics,
        private string $environmentId,
        private ProfileRecordLocation $recordLocation,
    ) {}

    /**
     * Creates a summary from one complete captured profile
     */
    public static function fromProfile(
        Profile $profile,
        string $environmentId,
        ProfileRecordLocation $recordLocation,
    ): self {
        return new self(
            request: $profile->getRequest(),
            metrics: $profile->getMetrics(),
            environmentId: $environmentId,
            recordLocation: $recordLocation,
        );
    }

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
     * Returns the referenced environment snapshot identifier
     */
    public function getEnvironmentId(): string
    {
        return $this->environmentId;
    }

    /**
     * Returns the exact LDJSON record containing the complete profile
     */
    public function getRecordLocation(): ProfileRecordLocation
    {
        return $this->recordLocation;
    }

    /**
     * Returns the generated profile identifier
     */
    public function getId(): string
    {
        return $this->request->getId();
    }

    /**
     * Returns the capture timestamp in Unix microseconds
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
}
