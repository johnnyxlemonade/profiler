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

namespace Lemonade\Profiler\Presentation\Asset;

/**
 * Carries one loaded profiler asset and its response content type
 */
final readonly class ProfilerAsset
{
    /**
     * Creates a loaded profiler asset
     */
    public function __construct(
        private string $content,
        private string $contentType,
    ) {}

    /**
     * Returns the asset body
     */
    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * Returns the HTTP content type
     */
    public function getContentType(): string
    {
        return $this->contentType;
    }
}
