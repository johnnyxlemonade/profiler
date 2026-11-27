<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture\Metadata;

/**
 * Carries one named runtime metadata value
 */
final readonly class CapturedMetadataValue
{
    /**
     * Creates a named runtime metadata value
     */
    public function __construct(
        private string $name,
        private ?string $value,
    ) {}

    /**
     * Returns the stable metadata name used for presentation labels
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the captured value when it was available
     */
    public function getValue(): ?string
    {
        return $this->value;
    }
}
