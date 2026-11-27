<?php

use Lemonade\Profiler\Presentation\History\ProfilerHistoryView;
use Lemonade\Profiler\Presentation\ProfilerTranslator;

/**
 * @var ProfilerHistoryView $historyView Prepared retained request history
 * @var ProfilerTranslator $translator Active UI translator
 * @var string $prefix Profiler route prefix
 * @var string $localeCode Active locale code
 * @var string $cs Czech locale code
 * @var string $en English locale code
 * @var \Closure(string, array<string, string|int|float>): string $tr Escaped translation helper
 */
?>
<!doctype html>
<html lang="<?= $localeCode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $tr('history.title') ?> · Lemonade Profiler</title>
    <script src="<?= $prefix ?>/assets/profiler-theme.js"></script>
    <link rel="stylesheet" href="<?= $prefix ?>/assets/profiler.css">
    <script type="module" src="<?= $prefix ?>/assets/history-controls.js"></script>
</head>
<body>
<header class="top">
    <div class="top-inner">
        <a class="brand" href="<?= $prefix ?>?lang=<?= $localeCode ?>"><img class="brand-symbol" src="<?= $prefix ?>/assets/symbol.svg" width="36" height="36" alt=""> Lemonade Profiler</a>
        <nav class="primary-nav" aria-label="<?= $tr('common.navigation') ?>"><a href="<?= $prefix ?>?lang=<?= $localeCode ?>" aria-current="page"><?= $tr('history.title') ?></a></nav>
        <div class="header-controls"><button class="theme-toggle" type="button" data-profiler-theme-toggle data-light-label="<?= $tr('common.switch_to_light_theme') ?>" data-dark-label="<?= $tr('common.switch_to_dark_theme') ?>" aria-label="<?= $tr('common.switch_to_dark_theme') ?>"><svg class="theme-icon theme-icon-sun" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 11a3 3 0 1 1 0-6 3 3 0 0 1 0 6m0 1a4 4 0 1 0 0-8 4 4 0 0 0 0 8M8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0m0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13m8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5M3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8m10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0m-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0m9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707M4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .708"/></svg><svg class="theme-icon theme-icon-moon" viewBox="0 0 16 16" aria-hidden="true"><path d="M6 .278a.77.77 0 0 1 .08.858 7.2 7.2 0 0 0-.878 3.46c0 4.021 3.278 7.277 7.318 7.277q.792-.001 1.533-.16a.79.79 0 0 1 .81.316.73.73 0 0 1-.031.893A8.35 8.35 0 0 1 8.344 16C3.734 16 0 12.286 0 7.71 0 4.266 2.114 1.312 5.124.06A.75.75 0 0 1 6 .278M4.858 1.311A7.27 7.27 0 0 0 1.025 7.71c0 4.02 3.279 7.276 7.319 7.276a7.32 7.32 0 0 0 5.205-2.162q-.506.063-1.029.063c-4.61 0-8.343-3.714-8.343-8.29 0-1.167.242-2.278.681-3.286"/></svg></button><nav class="language-switch" aria-label="<?= $tr('common.language') ?>"><a href="<?= $prefix ?>?lang=<?= $cs ?>" lang="<?= $cs ?>"<?= $localeCode === $cs ? ' aria-current="true"' : '' ?>>CS</a><span aria-hidden="true">/</span><a href="<?= $prefix ?>?lang=<?= $en ?>" lang="<?= $en ?>"<?= $localeCode === $en ? ' aria-current="true"' : '' ?>>EN</a></nav></div>
    </div>
</header>
<main>
    <nav class="breadcrumbs" aria-label="<?= $tr('common.breadcrumbs') ?>"><span>Lemonade Profiler</span><span aria-hidden="true">›</span><span aria-current="page"><?= $tr('history.title') ?></span></nav>
    <div class="page-heading"><div><h1><?= $tr('history.title') ?></h1><p class="muted"><?= $tr('history.description') ?></p></div><div class="heading-actions"><a class="button button-primary" href="/"><?= $tr('common.back_to_site') ?> <span aria-hidden="true">↗</span></a><a class="button" href="<?= $prefix ?>?lang=<?= $localeCode ?>"><?= $tr('history.refresh') ?> <span aria-hidden="true">↻</span></a></div></div>
    <section class="panel history-filters" aria-label="<?= $tr('history.filters') ?>">
        <form id="history-filters" class="history-filter-form" method="get" action="<?= $prefix ?>">
            <input type="hidden" name="lang" value="<?= $localeCode ?>">
            <div class="history-filter-field history-filter-search"><label for="history-search"><?= $tr('history.search') ?></label><div class="history-search-control"><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg><input id="history-search" name="search" type="search" value="<?= $this->escape($historyView->getFilter()->getSearch()) ?>" placeholder="<?= $tr('history.search_placeholder') ?>" maxlength="200" autocomplete="off"></div></div>
            <div class="history-filter-field"><label for="history-status"><?= $tr('common.status') ?></label><select id="history-status" name="status" data-profiler-select data-profiler-searchable data-search-placeholder="<?= $tr('history.select_search') ?>" data-no-results="<?= $tr('history.select_no_results') ?>"><option value=""><?= $tr('history.all_statuses') ?></option><?php foreach ($historyView->getStatusGroups() as $statusGroup): ?><optgroup label="<?= $this->escape($statusGroup->getLabel()) ?>"><?php foreach ($statusGroup->getStatuses() as $status): ?><option value="<?= $status->value ?>"<?= $historyView->getFilter()->getStatus() === $status ? ' selected' : '' ?>><?= $status->value ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
            <div class="history-filter-field"><label for="history-method"><?= $tr('common.method') ?></label><select id="history-method" name="method" data-profiler-select data-profiler-searchable data-search-placeholder="<?= $tr('history.select_search') ?>" data-no-results="<?= $tr('history.select_no_results') ?>"><option value=""><?= $tr('history.all_methods') ?></option><?php foreach ($historyView->getMethods() as $method): ?><option value="<?= $method->value ?>"<?= $historyView->getFilter()->getMethod() === $method ? ' selected' : '' ?>><?= $method->value ?></option><?php endforeach; ?></select></div>
            <div class="history-filter-field"><label for="history-period"><?= $tr('history.period') ?></label><select id="history-period" name="period" data-profiler-select><option value=""><?= $tr('history.all_periods') ?></option><?php foreach ([15, 30, 60] as $period): ?><option value="<?= $period ?>"<?= $historyView->getFilter()->getPeriodMinutes() === $period ? ' selected' : '' ?>><?= $tr('history.last_minutes', ['count' => $period]) ?></option><?php endforeach; ?></select></div>
            <div class="history-filter-actions"><button class="button button-primary" type="submit"><?= $tr('history.apply_filters') ?></button><?php if ($historyView->getFilter()->isActive()): ?><a class="button" href="<?= $this->escape($historyView->getClearUrl()) ?>"><?= $tr('history.clear_filters') ?></a><?php endif; ?></div>
        </form>
    </section>
    <section class="panel history-panel"><div class="panel-heading"><h2><?= $tr('history.latest') ?></h2><span><?= $tr('history.page_count', ['count' => count($historyView->getEntries())]) ?></span></div>
    <?php if ($historyView->getEntries() === []): ?>
        <?php if ($historyView->hasHistory()): ?><div class="empty"><h3><?= $tr('history.no_matches') ?></h3><p><a class="button" href="<?= $this->escape($historyView->getClearUrl()) ?>"><?= $tr('history.clear_filters') ?></a></p></div><?php else: ?><div class="empty"><h3><?= $tr('history.waiting') ?></h3><p><?= $tr('history.empty') ?></p></div><?php endif; ?>
    <?php else: ?>
        <div class="table-scroll"><table class="history-table"><thead><tr><th scope="col"><?= $tr('common.time') ?></th><th scope="col"><?= $tr('common.status') ?></th><th scope="col"><?= $tr('common.method') ?></th><th scope="col"><?= $tr('common.route') ?></th><th scope="col"><?= $tr('common.duration') ?></th><th scope="col"><?= $tr('history.sql_count_time') ?></th><th scope="col"><?= $tr('history.peak_memory') ?></th><th scope="col"><span class="visually-hidden"><?= $tr('common.details') ?></span></th></tr></thead><tbody>
        <?php foreach ($historyView->getEntries() as $entry):
            $profile = $entry->getProfile();
            $url = $prefix . '/request/' . $this->escape($profile->getId()) . '?lang=' . $localeCode;
            ?>
            <tr><td class="muted time-cell"><?= gmdate('Y-m-d H:i:s', (int) ($profile->getCreatedAt() / 1000000)) ?> UTC</td><td><span class="status <?= $profile->getStatus() >= 400 ? 'bad' : 'good' ?>"><?= $this->escape($profile->getStatus()) ?></span></td><td><span class="method method-<?= strtolower($this->escape($profile->getMethod())) ?>"><?= $this->escape($profile->getMethod()) ?></span></td><td class="route-cell"><a href="<?= $url ?>"><?= $this->escape($profile->getRoute() ?? $profile->getPath()) ?></a></td><td class="duration-cell"><strong><?= $this->ms($profile->getDurationMs()) ?></strong><svg class="duration-track" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= number_format($entry->getDurationWidth(), 2, '.', '') ?>" height="6" /></svg></td><td><?= $this->escape($profile->getSqlCount()) ?> <span class="muted">/ <?= $this->ms($profile->getSqlMs()) ?></span></td><td><?= $this->memory($profile->getPeakBytes()) ?></td><td><a class="inspect-link" href="<?= $url ?>"><?= $tr('history.inspect') ?> <span aria-hidden="true">→</span></a></td></tr>
        <?php endforeach; ?></tbody></table></div>
        <?php if ($historyView->getPreviousUrl() !== null || $historyView->getNextUrl() !== null): ?><nav id="history-pagination" class="history-pagination" aria-label="<?= $tr('history.pagination') ?>"><?php if ($historyView->getPreviousUrl() !== null): ?><a class="button" href="<?= $this->escape($historyView->getPreviousUrl()) ?>" rel="prev"><?= $tr('history.previous_page') ?></a><?php else: ?><span class="button" aria-disabled="true"><?= $tr('history.previous_page') ?></span><?php endif; ?><span class="history-pagination-status"><?= $tr('history.page_records', ['count' => count($historyView->getEntries())]) ?></span><?php if ($historyView->getNextUrl() !== null): ?><a class="button" href="<?= $this->escape($historyView->getNextUrl()) ?>" rel="next"><?= $tr('history.next_page') ?></a><?php else: ?><span class="button" aria-disabled="true"><?= $tr('history.next_page') ?></span><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?></section>
</main>
</body>
</html>
