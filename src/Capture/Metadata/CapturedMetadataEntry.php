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
 * Carries one bounded package or extension metadata entry
 */
final readonly class CapturedMetadataEntry
{
    /**
     * Creates a package or extension metadata entry
     */
    public function __construct(
        private string $name,
        private ?string $version,
        private ?string $dependency,
    ) {}

    /**
     * Returns the package or extension name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the reported version when available
     */
    public function getVersion(): ?string
    {
        return $this->version;
    }

    /**
     * Returns the Composer dependency classification when available
     */
    public function getDependency(): ?string
    {
        return $this->dependency;
    }
}
