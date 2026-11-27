<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture\Metadata;

/**
 * Carries server and Composer metadata shared by profiles from one environment
 */
final readonly class CapturedEnvironment
{
    /**
     * Creates a captured environment snapshot
     */
    public function __construct(
        private ?ServerMetadata $server,
        private ?ComposerMetadata $composer,
    ) {}

    /**
     * Returns captured server metadata when available
     */
    public function getServer(): ?ServerMetadata
    {
        return $this->server;
    }

    /**
     * Returns captured Composer metadata when available
     */
    public function getComposer(): ?ComposerMetadata
    {
        return $this->composer;
    }
}
