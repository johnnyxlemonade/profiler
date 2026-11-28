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
