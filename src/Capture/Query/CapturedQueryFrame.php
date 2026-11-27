<?php

declare(strict_types=1);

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
