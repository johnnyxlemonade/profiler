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

namespace Lemonade\Profiler\Presentation\Timeline;

use Lemonade\Profiler\Presentation\ProfilerTranslator;
use Lemonade\Profiler\Profile;

/**
 * Projects recorded checkpoints and renderer measurements into overlapping language-neutral intervals
 */
final readonly class ProfilerTimeline
{
    /**
     * Uses start checkpoint values as phase IDs while retaining measured renderer intervals
     * Missing starts are omitted and missing ends remain null
     * @return list<ProfilerTimelineInterval>
     */
    public function intervals(Profile $profile): array
    {
        $marks = [];
        foreach ($profile->getMarks() as $mark) {
            $marks[$mark->getName()] = $mark->getElapsedMs();
        }

        $intervals = [];
        foreach (ProfilerTimelinePhase::cases() as $phase) {
            $start = $phase->getStart();
            $end = $phase->getEnd();
            if (isset($marks[$start->value])) {
                $intervals[] = new ProfilerTimelineInterval(
                    phase: $start->value,
                    start: $marks[$start->value],
                    duration: isset($marks[$end->value]) ? max(0.0, $marks[$end->value] - $marks[$start->value]) : null,
                    template: null,
                    labelKey: ProfilerTranslator::phaseKey($start->value),
                );
            }
        }
        foreach ($profile->getRenderings() as $rendering) {
            $intervals[] = new ProfilerTimelineInterval(
                phase: 'render',
                start: $rendering->getStartMs(),
                duration: $rendering->getElapsedMs(),
                template: $rendering->getTemplate(),
                labelKey: ProfilerTranslator::phaseKey('render'),
            );
        }
        return $intervals;
    }
}
