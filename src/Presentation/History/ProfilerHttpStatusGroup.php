<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Presentation\History;

use Lemonade\Framework\Http\HttpStatus;

/**
 * Carries one localized HTTP status class and its framework enum cases
 */
final readonly class ProfilerHttpStatusGroup
{
    /**
     * Creates one status option group
     *
     * @param list<HttpStatus> $statuses
     */
    public function __construct(
        private string $label,
        private array $statuses,
    ) {}

    /**
     * Returns the localized status class label
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Returns framework status enum cases in numeric order
     *
     * @return list<HttpStatus>
     */
    public function getStatuses(): array
    {
        return $this->statuses;
    }
}
