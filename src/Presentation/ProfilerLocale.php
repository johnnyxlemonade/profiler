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

namespace Lemonade\Profiler\Presentation;

/**
 * Defines the bundled languages shared by PHP presentation and browser dictionaries.
 */
enum ProfilerLocale: string
{
    case Cs = 'cs';
    case En = 'en';
}
