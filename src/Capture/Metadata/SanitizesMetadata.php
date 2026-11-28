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
 * Shares the bounded runtime-text policy across the three metadata sources
 */
trait SanitizesMetadata
{
    /**
     * Rejects runtime metadata that exceeds the display limit or contains unexpected characters
     */
    private static function safe(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 160 && preg_match('~^[a-zA-Z0-9_.+ /():-]+$~D', $value) === 1 ? $value : null;
    }
}
