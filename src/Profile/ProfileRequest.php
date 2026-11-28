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

namespace Lemonade\Profiler\Profile;

/**
 * Carries the identity and HTTP metadata of one profiled request
 */
final readonly class ProfileRequest
{
    /**
     * Creates captured request identity and routing metadata
     */
    public function __construct(
        private string $id,
        private int $createdAt,
        private string $method,
        private ?int $status,
        private ProfileRoute $route,
    ) {}

    /**
     * Returns the generated profile identifier
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the capture timestamp in Unix microseconds
     */
    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    /**
     * Returns the HTTP request method
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Returns the response status when available
     */
    public function getStatus(): ?int
    {
        return $this->status;
    }

    /**
     * Returns the captured route and handler identity
     */
    public function getRoute(): ProfileRoute
    {
        return $this->route;
    }
}
