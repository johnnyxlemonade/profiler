<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture\Query;

/**
 * Carries one captured SQL binding in execution order
 */
final readonly class CapturedBinding
{
    /**
     * Creates a captured SQL binding
     */
    public function __construct(
        private int $position,
        private ?string $name,
        private string $type,
        private string|int|float|bool|null $value,
        private ?string $unavailableReason = null,
    ) {}

    /**
     * Returns the one-based execution position
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Returns the named placeholder when the binding is named
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Returns the captured PHP scalar type
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Returns the captured scalar value
     */
    public function getValue(): string|int|float|bool|null
    {
        return $this->value;
    }

    /**
     * Returns why the original value could not be retained
     */
    public function getUnavailableReason(): ?string
    {
        return $this->unavailableReason;
    }
}
