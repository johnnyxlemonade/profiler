<?php

/**
 * @var ProfilerRequestView $requestView Prepared request detail presentation
 * @var ProfilerTranslator $translator Active UI translator
 * @var string $prefix Profiler route prefix
 * @var string $localeCode Active locale code
 * @var string $cs Czech locale code
 * @var string $en English locale code
 * @var \Closure(string, array<string, string|int|float>): string $tr Escaped translation helper
 */

use Lemonade\Profiler\Presentation\Request\ProfilerRequestView;
use Lemonade\Profiler\Presentation\ProfilerTranslator;

$profile = $requestView->getProfile();
$comparisonView = $requestView->getComparison();
$comparison = $comparisonView->getComparison();
$durationDifference = $comparisonView->getDurationDifference();
$sqlDifference = $comparisonView->getSqlDifference();
$durationPercentLabel = $comparisonView->getDurationPercentLabel();

?>
<!doctype html>
<html lang="<?= $localeCode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $tr('request.title') ?> · Lemonade Profiler</title>
    <script src="<?= $prefix ?>/assets/profiler-theme.js"></script>
    <link rel="stylesheet" href="<?= $prefix ?>/assets/profiler.css">
</head>
<body class="request-page">
<header class="top">
    <div class="top-inner">
        <a class="brand" href="<?= $prefix ?>?lang=<?= $localeCode ?>"><img class="brand-symbol" src="<?= $prefix ?>/assets/symbol.svg" width="36" height="36" alt=""> Lemonade Profiler</a>
        <nav class="primary-nav" aria-label="<?= $tr('common.navigation') ?>"><a href="<?= $prefix ?>?lang=<?= $localeCode ?>"><?= $tr('history.title') ?></a><a href="#overview" aria-current="page"><?= $tr('request.title') ?></a></nav>
        <div class="header-controls"><button class="theme-toggle" type="button" data-profiler-theme-toggle data-light-label="<?= $tr('common.switch_to_light_theme') ?>" data-dark-label="<?= $tr('common.switch_to_dark_theme') ?>" aria-label="<?= $tr('common.switch_to_dark_theme') ?>"><svg class="theme-icon theme-icon-sun" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 11a3 3 0 1 1 0-6 3 3 0 0 1 0 6m0 1a4 4 0 1 0 0-8 4 4 0 0 0 0 8M8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0m0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13m8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5M3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8m10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0m-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0m9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707M4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .708"/></svg><svg class="theme-icon theme-icon-moon" viewBox="0 0 16 16" aria-hidden="true"><path d="M6 .278a.77.77 0 0 1 .08.858 7.2 7.2 0 0 0-.878 3.46c0 4.021 3.278 7.277 7.318 7.277q.792-.001 1.533-.16a.79.79 0 0 1 .81.316.73.73 0 0 1-.031.893A8.35 8.35 0 0 1 8.344 16C3.734 16 0 12.286 0 7.71 0 4.266 2.114 1.312 5.124.06A.75.75 0 0 1 6 .278M4.858 1.311A7.27 7.27 0 0 0 1.025 7.71c0 4.02 3.279 7.276 7.319 7.276a7.32 7.32 0 0 0 5.205-2.162q-.506.063-1.029.063c-4.61 0-8.343-3.714-8.343-8.29 0-1.167.242-2.278.681-3.286"/></svg></button><nav class="language-switch" aria-label="<?= $tr('common.language') ?>"><a href="<?= $prefix ?>/request/<?= $this->escape($profile->getId()) ?>?lang=<?= $cs ?>" lang="<?= $cs ?>"<?= $localeCode === $cs ? ' aria-current="true"' : '' ?>>CS</a><span aria-hidden="true">/</span><a href="<?= $prefix ?>/request/<?= $this->escape($profile->getId()) ?>?lang=<?= $en ?>" lang="<?= $en ?>"<?= $localeCode === $en ? ' aria-current="true"' : '' ?>>EN</a></nav></div>
    </div>
</header>
<main>
    <nav class="breadcrumbs" aria-label="<?= $tr('common.breadcrumbs') ?>"><a href="<?= $prefix ?>?lang=<?= $localeCode ?>"><?= $tr('history.title') ?></a><span aria-hidden="true">›</span><span aria-current="page"><?= $this->escape($profile->getRoute() ?? $profile->getPath() ?? $translator->translate('overview.unmatched')) ?></span></nav>
    <div class="page-heading request-heading"><div><h1><span class="method method-<?= strtolower($this->escape($profile->getMethod())) ?>"><?= $this->escape($profile->getMethod()) ?></span> <span class="request-route"><?= $this->escape($profile->getRoute() ?? $profile->getPath() ?? $translator->translate('overview.unmatched')) ?></span></h1><p class="muted"><?= $this->escape($profile->getId()) ?> · <?= gmdate('Y-m-d H:i:s', (int) ($profile->getCreatedAt() / 1000000)) ?> UTC</p></div><div class="heading-actions"><a class="button" href="<?= $prefix ?>?lang=<?= $localeCode ?>">← <?= $tr('request.back_history') ?></a><a class="button button-primary" href="/"><?= $tr('common.back_to_site') ?> <span aria-hidden="true">↗</span></a></div></div>

    <div class="metrics">
        <div class="metric"><span><?= $tr('overview.http_status') ?></span><strong><span class="status <?= $profile->getStatus() >= 400 ? 'bad' : 'good' ?>"><?= $this->escape($profile->getStatus()) ?></span></strong></div>
        <div class="metric"><span><?= $tr('overview.request_duration') ?></span><strong><?= $this->ms($profile->getDurationMs()) ?></strong>
            <div class="metric-comparison">
                <?php if ($comparison === null): ?><small class="metric-reference"><?= $tr($comparisonView->getMissingNoteKey()) ?></small>
                <?php else: ?>
                    <span class="metric-change <?= $durationDifference > 0 ? 'metric-change--worse' : ($durationDifference < 0 ? 'metric-change--better' : '') ?>"><?= $durationDifference > 0 ? '↑ ' : ($durationDifference < 0 ? '↓ ' : '') ?><?php if ($durationPercentLabel !== null && $durationDifference != 0): ?><?= $this->escape(($durationDifference > 0 ? '+' : '−') . $durationPercentLabel) ?> · <?php endif; ?><?= $tr($durationDifference > 0 ? 'comparison.slower' : ($durationDifference < 0 ? 'comparison.faster' : 'comparison.unchanged')) ?></span>
                    <small class="metric-reference"><?= $tr('comparison.average_duration', ['time' => $this->ms($comparison->getAverageDurationMs()), 'requests' => $translator->previousRequestCount($comparison->getCount())]) ?></small>
                <?php endif; ?>
            </div>
        </div>
        <div class="metric"><span><?= $tr('overview.sql_queries') ?></span><strong><?= $this->escape($profile->getSqlCount()) ?></strong>
            <div class="metric-comparison">
                <?php if ($comparison === null): ?><small class="metric-reference"><?= $this->escape($this->ms($profile->getSqlMs())) ?> · <?= $tr($comparisonView->getMissingNoteKey()) ?></small>
                <?php else: ?>
                    <span class="metric-change <?= $sqlDifference > 0 ? 'metric-change--worse' : ($sqlDifference < 0 ? 'metric-change--better' : '') ?>"><?= $sqlDifference > 0 ? '↑ ' : ($sqlDifference < 0 ? '↓ ' : '') ?><?= $sqlDifference == 0 ? $tr('comparison.sql_unchanged', ['average' => $this->queryAverage($comparison->getAverageSqlCount())]) : $tr('comparison.sql_difference', ['difference' => ($sqlDifference > 0 ? '+' : '−') . $this->queryAverage(abs($sqlDifference)), 'average' => $this->queryAverage($comparison->getAverageSqlCount())]) ?></span>
                    <small class="metric-reference"><?= $tr('comparison.sql_time', ['current' => $this->ms($profile->getSqlMs()), 'average' => $this->ms($comparison->getAverageSqlMs())]) ?></small>
                <?php endif; ?>
            </div>
        </div>
        <div class="metric"><span><?= $tr('overview.peak_memory') ?></span><strong><?= $this->memory($profile->getPeakBytes()) ?></strong></div>
    </div>

    <nav class="tabs" aria-label="<?= $tr('overview.sections') ?>">
        <a href="#overview"><?= $tr('overview.title') ?></a>
        <a href="#timeline"><?= $tr('timeline.title') ?></a>
        <a href="#database"><?= $tr('database.title') ?></a>
        <a href="#rendering"><?= $tr('rendering.title') ?></a>
        <a href="#session"><?= $tr('session.title') ?></a>
        <a href="#server"><?= $tr('server.title') ?></a>
        <a href="#composer"><?= $tr('composer.title') ?></a>
    </nav>

    <div class="overview-grid">
    <section class="panel" id="overview">
        <div class="panel-heading"><h2><?= $tr('overview.basic_information') ?></h2><span><?= $tr('overview.safe') ?></span></div>
        <dl>
            <dt><?= $tr('common.time') ?></dt><dd><?= gmdate('Y-m-d H:i:s', (int) ($profile->getCreatedAt() / 1000000)) ?> UTC</dd>
            <dt><?= $tr('common.method') ?></dt><dd><?= $this->escape($profile->getMethod()) ?></dd>
            <dt><?= $tr('common.status') ?></dt><dd><?= $this->escape($profile->getStatus()) ?></dd>
            <dt><?= $tr('common.duration') ?></dt><dd><?= $this->ms($profile->getDurationMs()) ?></dd>
            <dt><?= $tr('common.route') ?></dt><dd><?= $this->escape($profile->getRoute()) ?></dd>
            <dt><?= $tr('overview.route_template') ?></dt><dd><?= $this->escape($profile->getPath()) ?></dd>
            <dt><?= $tr('common.controller') ?></dt><dd><code><?= $this->escape($profile->getController()) ?></code></dd>
            <dt><?= $tr('common.action') ?></dt><dd><?= $this->escape($profile->getAction()) ?></dd>
            <dt><?= $tr('overview.connection') ?></dt><dd><?= $profile->getConnectionMs() === null ? '—' : $this->ms($profile->getConnectionMs()) ?></dd>
            <dt><?= $tr('overview.profile_id') ?></dt><dd><code><?= $this->escape($profile->getId()) ?></code></dd>
        </dl>
    </section>
    <section class="panel" aria-labelledby="breakdown-heading">
        <div class="panel-heading"><h2 id="breakdown-heading"><?= $tr('overview.time_breakdown') ?></h2><span><?= $tr('timeline.measured') ?></span></div>
        <?php if ($requestView->getBreakdown() === []): ?>
            <div class="empty"><h3><?= $tr('overview.breakdown_unavailable') ?></h3><p><?= $tr('overview.breakdown_missing') ?></p></div>
        <?php else: ?>
            <div class="breakdown-content">
                <div class="donut" aria-label="<?= $tr('overview.time_breakdown') ?>">
                    <svg viewBox="0 0 100 100" aria-hidden="true"><circle class="donut-track" cx="50" cy="50" r="42" />
                        <?php $donutOffset = 0.0; foreach ($requestView->getBreakdown() as $index => $slice):
                            $arc = 263.8938 * $slice->getPercent() / 100;
                            ?><circle class="donut-segment donut-segment-<?= $index ?>" cx="50" cy="50" r="42" stroke-dasharray="<?= number_format($arc, 4, '.', '') ?> 263.8938" stroke-dashoffset="<?= number_format(-$donutOffset, 4, '.', '') ?>" /><?php $donutOffset += $arc; endforeach; ?>
                    </svg>
                    <div class="donut-center"><strong><?= $this->ms($profile->getDurationMs()) ?></strong><span><?= $tr('overview.total') ?></span></div>
                </div>
                <ul class="breakdown-legend">
                    <?php foreach ($requestView->getBreakdown() as $index => $slice):
                        $label = $slice->getPhase() === 'render' ? $tr('rendering.title') : ($slice->getPhase() === 'controller_action_started' ? $tr('overview.controller_exclusive') : $tr(ProfilerTranslator::phaseKey($slice->getPhase())));
                        ?><li><span class="legend-dot donut-segment-<?= $index ?>" aria-hidden="true"></span><span class="legend-label"><?= $label ?></span><strong><?= $this->ms($slice->getDuration()) ?></strong><span class="legend-percent"><?= $slice->getPercent() > 0 && $slice->getPercent() < 1 ? $tr('overview.less_than_one_percent') : number_format($slice->getPercent(), 0) . ' %' ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p class="breakdown-note"><?= $tr('overview.breakdown_note') ?></p>
        <?php endif; ?>
    </section>
    </div>

    <section class="panel" id="timeline">
        <div class="panel-heading"><h2><?= $tr('timeline.title') ?></h2><span><?= $tr('timeline.measured') ?></span></div>
        <p class="note"><?= $tr('timeline.note') ?></p>
        <div class="timeline">
            <?php foreach ($requestView->getIntervals() as $interval):
                $left = min(100.0, 100 * $interval->getStart() / max(0.001, $profile->getDurationMs()));
                $width = min(100.0 - $left, 100 * ($interval->getDuration() ?? 0) / max(0.001, $profile->getDurationMs()));
                $render = $interval->getPhase() === 'render';
                ?>
                <div class="span-row<?= $render ? ' span-row--render' : '' ?><?= $interval->getDuration() === null ? ' span-row--incomplete' : '' ?>">
                    <div class="span-label"><?= $tr($interval->getLabelKey(), ['template' => $interval->getTemplate() ?? '']) ?>
                        <small><?= $interval->getDuration() === null ? $tr('timeline.end_missing') : $this->ms($interval->getDuration()) ?> · <?= $tr('timeline.starts_at', ['time' => $this->ms($interval->getStart())]) ?></small>
                    </div>
                    <svg class="track" aria-hidden="true" viewBox="0 0 100 20" preserveAspectRatio="none"><rect x="<?= number_format($left, 4, '.', '') ?>" width="<?= number_format($interval->getDuration() === null ? 0.25 : $width, 4, '.', '') ?>" height="20" rx="0.5" /></svg>
                </div>
            <?php endforeach; ?>
            <div class="timeline-axis" aria-hidden="true"><span></span><div><?php for ($tick = 0; $tick <= 4; ++$tick): ?><span><?= $this->ms($profile->getDurationMs() * $tick / 4) ?></span><?php endfor; ?></div></div>
        </div>
        <details><summary><?= $tr('timeline.raw') ?></summary><dl>
            <?php foreach ($requestView->getMarks() as $mark): ?>
                <dt><?= $this->escape($mark->getName()) ?></dt><dd><?= $this->ms($mark->getElapsedMs()) ?></dd>
            <?php endforeach; ?>
        </dl></details>
    </section>

    <div class="data-grid">
    <section class="panel" id="database">
        <div class="panel-heading">
            <h2><?= $tr('database.title') ?></h2>
            <span><?= $this->escape($translator->queryCount($profile->getSqlCount())) ?> · <?= $this->ms($profile->getSqlMs()) ?></span>
        </div>
        <p class="note"><?= $tr('database.note') ?></p>

        <?php if ($profile->getSqlCount() > count($requestView->getQueries())): ?>
            <p class="note"><?= $tr('database.limit') ?></p>
        <?php endif; ?>

        <?php if ($requestView->getQueries() === []): ?>
            <div class="empty">
                <h3><?= $tr('database.empty_title') ?></h3>
                <p><?= $tr('database.empty') ?></p>
            </div>
        <?php else: ?>
            <div class="table-scroll database-scroll">
                <table class="database-table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col"><?= $tr('common.duration') ?></th>
                            <th scope="col"><?= $tr('database.query') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($requestView->getQueries() as $queryView): ?>
                        <?php
                        $query = $queryView->getQuery();
                        $fingerprint = $query->getFingerprint();
                        $repeats = $queryView->getRepeatCount();
                        $source = $queryView->getSource();
                        ?>
                        <tr>
                            <td><?= $this->escape($query->getOrder()) ?></td>
                            <td class="query-time <?= $query->isSlow() ? 'slow' : '' ?>">
                                <?= $this->ms($query->getElapsedMs()) ?>
                                <?php if ($query->isSlow()): ?>
                                    <small><?= $tr('database.slow') ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="sql-cell">
                                <details class="query-details">
                                    <summary>
                                        <code><?= $this->escape($queryView->getSummarySql()) ?></code>
                                        <?php if ($repeats > 1): ?>
                                            <span class="query-badge"><?= $tr('database.duplicate', ['count' => $repeats]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($queryView->isSuspectedNPlusOne()): ?>
                                            <span class="query-badge"><?= $tr('database.n_plus_one') ?></span>
                                        <?php endif; ?>
                                    </summary>
                                    <div class="query-detail-body">
                                        <h3><?= $tr('database.query') ?></h3>
                                        <pre><code><?= $this->escape($queryView->getDisplayedSql()) ?></code></pre>

                                        <h3><?= $tr('common.duration') ?></h3>
                                        <p><?= $this->ms($query->getElapsedMs()) ?></p>

                                        <h3><?= $tr('database.source') ?></h3>
                                        <?php if ($source === null): ?>
                                            <p><?= $tr('common.unavailable') ?></p>
                                        <?php else: ?>
                                            <p>
                                                <code><?= $this->escape($queryView->getSourceCallable()) ?></code><br>
                                                <code><?= $this->escape($source->getFile() . ':' . $source->getLine()) ?></code>
                                            </p>
                                        <?php endif; ?>

                                        <?php if ($fingerprint !== null): ?>
                                            <h3><?= $tr('database.fingerprint') ?></h3>
                                            <p><code><?= $this->escape($fingerprint) ?></code></p>
                                        <?php endif; ?>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" id="rendering">
        <div class="panel-heading"><h2><?= $tr('rendering.title') ?></h2><span><?= $tr('rendering.subtitle') ?></span></div>
        <p class="note"><?= $tr('rendering.note') ?></p>
        <?php if ($requestView->getRenderings() === []): ?>
            <div class="empty"><h3><?= $tr('rendering.empty_title') ?></h3><p><?= $tr('rendering.empty') ?></p></div>
        <?php else: ?>
            <div class="table-scroll"><table class="render-table">
                <thead><tr><th scope="col">#</th><th scope="col"><?= $tr('common.template') ?></th><th scope="col"><?= $tr('common.duration') ?></th><th scope="col"><?= $tr('common.result') ?></th></tr></thead>
                <tbody><?php foreach ($requestView->getRenderings() as $rendering): ?>
                    <tr><td><?= $rendering->getOrder() ?></td><td class="template-cell"><code><?= $this->escape($rendering->getTemplate()) ?></code></td><td><?= $this->ms($rendering->getElapsedMs()) ?></td><td><?= $rendering->isCompleted() ? $tr('common.completed') : $tr('common.interrupted') ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
    </div>

    <div class="diagnostics-grid">
    <?php foreach ($requestView->getDiagnosticPanels() as $diagnosticPanel): ?>
        <?php
        $key = $diagnosticPanel->getKey();
        $section = $diagnosticPanel->getSection();
        ?>
        <section class="panel" id="<?= $key ?>">
            <div class="panel-heading">
                <h2><?= $tr($diagnosticPanel->getTitleKey()) ?></h2>
                <span><?= $tr('diagnostics.subtitle') ?></span>
            </div>

            <?php if ($section === null): ?>
                <p class="note"><?= $tr('common.unavailable') ?></p>
            <?php else: ?>
                <?php if ($key === 'session'): ?>
                    <p class="note"><?= $tr('session.note') ?></p>
                <?php endif; ?>

                <?php if ($key === 'composer'): ?>
                    <p class="note"><?= $tr('composer.note') ?></p>
                <?php endif; ?>

                <dl>
                <?php foreach ($section->getValues() as $metadataValue): ?>
                    <?php
                    $metadataName = $metadataValue->getName();
                    $metadataText = $metadataValue->getValue();
                    $translatedMetadataValue = $metadataText !== null
                        && in_array($metadataName, ['status', 'secure', 'httponly', 'dependency_classification'], true);
                    ?>
                    <dt><?= $tr('diagnostics.' . $metadataName) ?></dt>
                    <dd><?= $translatedMetadataValue ? $tr('common.' . $metadataText) : $this->escape($requestView->getDisplayValue($metadataText)) ?></dd>
                <?php endforeach; ?>
                </dl>

                <?php if ($section->getEntries() !== []): ?>
                    <details class="entry-details">
                        <summary>
                            <span class="entry-title"><?= $key === 'server' ? $tr('server.php_extensions') : $tr('composer.packages') ?></span>
                            <span class="entry-actions">
                                <span class="entry-count"><?= count($section->getEntries()) ?></span>
                                <svg class="entry-chevron" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708" /></svg>
                            </span>
                        </summary>
                        <div class="table-scroll">
                            <table class="diagnostic-table">
                                <caption class="visually-hidden"><?= $key === 'server' ? $tr('server.php_extensions') : $tr('composer.packages') ?></caption>
                                <thead>
                                    <tr>
                                        <th scope="col"><?= $key === 'server' ? $tr('server.php_extension') : $tr('common.package') ?></th>
                                        <th scope="col"><?= $tr('common.version') ?></th>
                                        <?php if ($key === 'composer'): ?>
                                            <th scope="col"><?= $tr('composer.dependency_type') ?></th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($section->getEntries() as $metadataEntry): ?>
                                    <?php $metadataDependency = $metadataEntry->getDependency(); ?>
                                    <tr>
                                        <td><code><?= $this->escape($metadataEntry->getName()) ?></code></td>
                                        <td><?= $this->escape($requestView->getDisplayValue($metadataEntry->getVersion())) ?></td>
                                        <?php if ($key === 'composer'): ?>
                                            <td><?= in_array($metadataDependency, ['direct', 'development', 'transitive'], true) ? $tr('composer.dependency.' . $metadataDependency) : $tr('common.unavailable') ?></td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    </div>
    <p class="footnote"><?= $tr('request.footnote') ?></p>
</main>
</body>
</html>
