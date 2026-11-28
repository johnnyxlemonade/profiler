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
 * Carries the matched route and handler identity for one profiled request
 */
final readonly class ProfileRoute
{
    /**
     * Creates captured route and handler metadata
     */
    public function __construct(
        private ?string $name,
        private ?string $path,
        private ?string $controller,
        private ?string $action,
    ) {}

    /**
     * Returns the matched route name when available
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Returns the matched route path when available
     */
    public function getPath(): ?string
    {
        return $this->path;
    }

    /**
     * Returns the matched controller when available
     */
    public function getController(): ?string
    {
        return $this->controller;
    }

    /**
     * Returns the matched action when available
     */
    public function getAction(): ?string
    {
        return $this->action;
    }
}
