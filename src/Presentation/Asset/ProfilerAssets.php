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

use RuntimeException;

/**
 * Serves only package assets explicitly exposed by profiler HTTP endpoints
 */
final readonly class ProfilerAssets
{
    /**
     * Loads an exact allowlisted public asset name
     *
     * @throws RuntimeException When an allowlisted package file cannot be read
     */
    public function load(string $name): ?ProfilerAsset
    {
        $definition = ProfilerAssetDefinition::tryFrom($name);
        if ($definition === null) {
            return null;
        }

        $content = file_get_contents(__DIR__ . '/../../../resources/assets/' . $definition->getPath());
        if ($content === false) {
            throw new RuntimeException('Profiler asset unavailable.');
        }

        return new ProfilerAsset($content, $definition->getContentType());
    }
}
