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

use Lemonade\Profiler\Capture\CapturedMark;
use Lemonade\Profiler\Capture\CapturedRendering;
use Lemonade\Profiler\Capture\Metadata\CapturedDiagnostics;
use Lemonade\Profiler\Capture\Query\CapturedQuery;

/**
 * Carries bounded diagnostic objects retained for one profile
 */
final readonly class ProfileDetails
{
    /**
     * Creates retained diagnostic collections
     *
     * @param list<CapturedQuery> $queries
     * @param list<CapturedRendering> $renderings
     * @param list<CapturedMark> $marks
     */
    public function __construct(
        private array $queries,
        private array $renderings,
        private array $marks,
        private CapturedDiagnostics $diagnostics,
    ) {}

    /**
     * Returns captured queries in execution order
     *
     * @return list<CapturedQuery>
     */
    public function getQueries(): array
    {
        return $this->queries;
    }

    /**
     * Returns captured rendering intervals in invocation order
     *
     * @return list<CapturedRendering>
     */
    public function getRenderings(): array
    {
        return $this->renderings;
    }

    /**
     * Returns measured framework checkpoints in capture order
     *
     * @return list<CapturedMark>
     */
    public function getMarks(): array
    {
        return $this->marks;
    }

    /**
     * Returns the concrete runtime metadata sections
     */
    public function getDiagnostics(): CapturedDiagnostics
    {
        return $this->diagnostics;
    }
}
