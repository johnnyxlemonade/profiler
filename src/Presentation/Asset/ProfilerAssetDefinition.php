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

/**
 * Defines the finite allowlist of public profiler assets
 */
enum ProfilerAssetDefinition: string
{
    case ProfilerCss = 'profiler.css';
    case ToolbarCss = 'toolbar.css';
    case ToolbarJs = 'toolbar.js';
    case ProfilerToolbarJs = 'profiler-toolbar.js';
    case RequestMonitorJs = 'request-monitor.js';
    case ProfilerThemeJs = 'profiler-theme.js';
    case HistoryControlsJs = 'history-controls.js';
    case IconsJs = 'icons.js';
    case FormatJs = 'format.js';
    case SymbolSvg = 'symbol.svg';

    /**
     * Returns the asset path relative to package resources
     */
    public function getPath(): string
    {
        return match ($this) {
            self::ProfilerCss => 'css/profiler.css',
            self::ToolbarCss => 'css/toolbar.css',
            self::ToolbarJs => 'js/toolbar.js',
            self::ProfilerToolbarJs => 'js/profiler-toolbar.js',
            self::RequestMonitorJs => 'js/request-monitor.js',
            self::ProfilerThemeJs => 'js/profiler-theme.js',
            self::HistoryControlsJs => 'js/history-controls.js',
            self::IconsJs => 'js/icons.js',
            self::FormatJs => 'js/format.js',
            self::SymbolSvg => 'brand/symbol.svg',
        };
    }

    /**
     * Returns the asset HTTP content type
     */
    public function getContentType(): string
    {
        return match ($this) {
            self::ProfilerCss, self::ToolbarCss => 'text/css; charset=utf-8',
            self::ToolbarJs,
            self::ProfilerToolbarJs,
            self::RequestMonitorJs,
            self::ProfilerThemeJs,
            self::HistoryControlsJs,
            self::IconsJs,
            self::FormatJs => 'text/javascript; charset=utf-8',
            self::SymbolSvg => 'image/svg+xml',
        };
    }
}
