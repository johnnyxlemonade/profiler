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

use Lemonade\Framework\Observability\Http\HttpCheckpoint;

/**
 * Defines one framework checkpoint interval displayed on the profiler timeline
 */
enum ProfilerTimelinePhase
{
    case Configuration;
    case Bootstrap;
    case Routes;
    case RouteMatch;
    case ControllerResolution;
    case ControllerAction;
    case ResponseCreation;

    /**
     * Returns the checkpoint starting this phase
     */
    public function getStart(): HttpCheckpoint
    {
        return match ($this) {
            self::Configuration => HttpCheckpoint::RequestStarted,
            self::Bootstrap => HttpCheckpoint::BootstrapStarted,
            self::Routes => HttpCheckpoint::ProvidersBooted,
            self::RouteMatch => HttpCheckpoint::RouteMatchStarted,
            self::ControllerResolution => HttpCheckpoint::ControllerResolutionStarted,
            self::ControllerAction => HttpCheckpoint::ControllerActionStarted,
            self::ResponseCreation => HttpCheckpoint::ControllerActionFinished,
        };
    }

    /**
     * Returns the checkpoint ending this phase
     */
    public function getEnd(): HttpCheckpoint
    {
        return match ($this) {
            self::Configuration => HttpCheckpoint::ConfigurationLoaded,
            self::Bootstrap => HttpCheckpoint::ProvidersBooted,
            self::Routes => HttpCheckpoint::RoutesRegistered,
            self::RouteMatch => HttpCheckpoint::RouteMatched,
            self::ControllerResolution => HttpCheckpoint::ControllerResolved,
            self::ControllerAction => HttpCheckpoint::ControllerActionFinished,
            self::ResponseCreation => HttpCheckpoint::ResponseCreated,
        };
    }
}
