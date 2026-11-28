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
