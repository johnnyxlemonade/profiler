<?php

declare(strict_types=1);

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
