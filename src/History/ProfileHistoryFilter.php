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

use InvalidArgumentException;
use Lemonade\Framework\Http\HttpStatus;
use Lemonade\Framework\Http\Request\HttpMethod;

/**
 * Carries validated server-side filters for profile history
 */
final readonly class ProfileHistoryFilter
{
    /**
     * Creates one bounded history filter
     */
    public function __construct(
        private string $search = '',
        private ?HttpStatus $status = null,
        private ?HttpMethod $method = null,
        private ?int $periodMinutes = null,
    ) {
        if (strlen($search) > 200 || !mb_check_encoding($search, 'UTF-8')
            || ($periodMinutes !== null && !in_array($periodMinutes, [15, 30, 60], true))) {
            throw new InvalidArgumentException('Invalid profile history filter.');
        }
    }

    /**
     * Reports whether one summary belongs to this filter at the supplied time
     */
    public function matches(ProfileSummary $profile, int $nowMilliseconds): bool
    {
        if ($this->search !== '') {
            $searchable = mb_strtolower(trim(
                ($profile->getRoute() ?? '') . ' '
                . ($profile->getPath() ?? '') . ' '
                . ($profile->getController() ?? ''),
            ));
            if (!str_contains($searchable, mb_strtolower($this->search))) {
                return false;
            }
        }

        if ($this->status !== null && $profile->getStatus() !== $this->status->value) {
            return false;
        }

        if ($this->method !== null && $profile->getMethod() !== $this->method->value) {
            return false;
        }

        return $this->periodMinutes === null
            || $profile->getCreatedAt() / 1000 >= $nowMilliseconds - $this->periodMinutes * 60000;
    }

    /**
     * Returns the normalized free-text search
     */
    public function getSearch(): string
    {
        return $this->search;
    }

    /**
     * Returns the exact HTTP status filter
     */
    public function getStatus(): ?HttpStatus
    {
        return $this->status;
    }

    /**
     * Returns the exact request method filter
     */
    public function getMethod(): ?HttpMethod
    {
        return $this->method;
    }

    /**
     * Returns the selected recent time window in minutes
     */
    public function getPeriodMinutes(): ?int
    {
        return $this->periodMinutes;
    }

    /**
     * Reports whether at least one server-side filter is active
     */
    public function isActive(): bool
    {
        return $this->search !== '' || $this->status !== null || $this->method !== null || $this->periodMinutes !== null;
    }
}
