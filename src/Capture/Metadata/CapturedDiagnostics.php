<?php

declare(strict_types=1);

namespace Lemonade\Profiler\Capture\Metadata;

/**
 * Carries request metadata together with its shared environment snapshot
 */
final readonly class CapturedDiagnostics
{
    /**
     * Creates captured runtime diagnostics
     */
    public function __construct(
        private ?SessionMetadata $session,
        private CapturedEnvironment $environment,
    ) {}

    /**
     * Returns captured session metadata when available
     */
    public function getSession(): ?SessionMetadata
    {
        return $this->session;
    }

    /**
     * Returns the shared server and Composer environment snapshot
     */
    public function getEnvironment(): CapturedEnvironment
    {
        return $this->environment;
    }

    /**
     * Returns captured server metadata when available
     */
    public function getServer(): ?ServerMetadata
    {
        return $this->environment->getServer();
    }

    /**
     * Returns captured Composer metadata when available
     */
    public function getComposer(): ?ComposerMetadata
    {
        return $this->environment->getComposer();
    }

    /**
     * Returns available sections by their stable presentation names
     *
     * @return array<string, CapturedMetadataSectionInterface>
     */
    public function getSections(): array
    {
        $sections = [];

        if ($this->session !== null) {
            $sections['session'] = $this->session;
        }

        $server = $this->environment->getServer();
        if ($server !== null) {
            $sections['server'] = $server;
        }

        $composer = $this->environment->getComposer();
        if ($composer !== null) {
            $sections['composer'] = $composer;
        }

        return $sections;
    }
}
