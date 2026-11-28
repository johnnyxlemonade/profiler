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

namespace Lemonade\Profiler\Presentation\Request;

use Lemonade\Profiler\Capture\Metadata\CapturedMetadataSectionInterface;

/**
 * Describes one runtime metadata panel for request presentation
 */
final readonly class ProfilerDiagnosticPanel
{
    /**
     * Creates a runtime metadata panel
     */
    public function __construct(
        private string $key,
        private string $titleKey,
        private ?CapturedMetadataSectionInterface $section,
    ) {}

    /**
     * Returns the panel identifier
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * Returns the translated-title dictionary key
     */
    public function getTitleKey(): string
    {
        return $this->titleKey;
    }

    /**
     * Returns captured metadata when available
     */
    public function getSection(): ?CapturedMetadataSectionInterface
    {
        return $this->section;
    }
}
