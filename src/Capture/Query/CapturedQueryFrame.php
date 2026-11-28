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

namespace Lemonade\Profiler\Capture\Query;

/**
 * Identifies the first relevant caller of a captured SQL query
 */
final readonly class CapturedQueryFrame
{
    /**
     * Creates a captured SQL call frame
     */
    public function __construct(
        private ?string $class,
        private string $method,
        private string $file,
        private int $line,
    ) {}

    /**
     * Returns the caller class when the frame belongs to a class
     */
    public function getClass(): ?string
    {
        return $this->class;
    }

    /**
     * Returns the caller method or function
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Returns the file containing the query call site
     */
    public function getFile(): string
    {
        return $this->file;
    }

    /**
     * Returns the query call-site line
     */
    public function getLine(): int
    {
        return $this->line;
    }
}
