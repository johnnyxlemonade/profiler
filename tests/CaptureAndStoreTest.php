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

namespace Lemonade\Profiler\Tests;

use InvalidArgumentException;
use Lemonade\Framework\Database\Connection\DatabaseDialect;
use Lemonade\Framework\Observability\Http\HttpMetrics;
use Lemonade\Profiler\Capture\Metadata\CapturedEnvironment;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Capture\ProfilerCapture;
use Lemonade\Profiler\Capture\Query\CapturedBinding;
use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\History\ProfileHistoryFilter;
use Lemonade\Profiler\History\ProfileHistoryQuery;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Http\ProfilerResponseDecorator;
use Lemonade\Profiler\Presentation\ProfilerLocale;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeline;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\ProfileStore;
use Lemonade\Profiler\Storage\Serialization\ProfileStorageCodec;
use Lemonade\Profiler\Tests\Support\TestApplication;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class CaptureAndStoreTest extends TestCase
{
    public function testCaptureCountsEarlyAndLateSqlAndBoundsDetails(): void
    {
        $context = new ProfileContext(config: new ProfilerConfig(maxQueries: 1, maxRenderings: 1), fingerprintNormalizer: new SqlFingerprintNormalizer(), startedNs: hrtime(true));
        $context->queryCompleted("SELECT 'private'", 110.0, true);
        $context->queryCompleted('SELECT after', 3.0, true);
        $first = $context->beginRendering('page');
        $context->endRendering($first, true);
        self::assertNull($context->beginRendering('ignored'));
        $metrics = new HttpMetrics(durationMs: 120.0, phpPeakMemoryBytes: 1024, sqlCount: 3, sqlMs: 115.0);
        $context->completed($metrics);
        $context->queryCompleted('SELECT ignored', 20.0, true);
        $profile = $context->snapshot('GET', 200, null);
        $storedProfile = ProfileStorageCodec::toArray($profile);
        self::assertSame($metrics->sqlCount(), $storedProfile['sql_count']);
        self::assertSame($metrics->sqlMs(), $storedProfile['sql_ms']);
        self::assertSame($metrics->durationMs(), $storedProfile['duration_ms']);
        self::assertSame($metrics->phpPeakMemoryBytes(), $storedProfile['peak_bytes']);
        self::assertCount(1, $storedProfile['queries']);
        self::assertTrue($storedProfile['queries'][0]['slow']);
        self::assertSame("SELECT 'private'", $storedProfile['queries'][0]['sql']);
        self::assertCount(1, $storedProfile['renderings']);
    }

    public function testQueryDetailsPreserveBindingsAndGroupRepeatedShape(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $trace = [
            ['class' => 'Lemonade\\Framework\\Database\\Driver\\Pdo\\PdoConnection', 'function' => 'select', 'file' => '/var/www/html/app/Rental/RentalRepository.php', 'line' => 42],
            ['class' => 'App\\Rental\\RentalRepository', 'function' => 'find', 'file' => '/var/www/html/public/index.php', 'line' => 10],
        ];
        foreach ([1, 2, 3] as $id) {
            $context->queryCompleted('SELECT `id` FROM `cms_rental` WHERE `id` = :id', 1.0, true, ['id' => 'secret-' . $id], DatabaseDialect::Mysql, $trace);
        }
        $context->completed(new HttpMetrics(5.0, 1024, 3, 3.0));
        $profile = $context->snapshot('GET', 200, null);
        $storedProfile = ProfileStorageCodec::toArray($profile);
        $queries = $storedProfile['queries'];
        $capturedQuery = $profile->getQueries()[0];
        self::assertInstanceOf(CapturedQuery::class, $capturedQuery);
        self::assertInstanceOf(CapturedBinding::class, $capturedQuery->getBindings()[0]);
        self::assertSame('secret-1', $capturedQuery->getBindings()[0]->getValue());
        self::assertSame([[
            'position' => 1,
            'name' => 'id',
            'type' => 'string',
            'value' => 'secret-1',
            'unavailable_reason' => null,
        ]], $queries[0]['bindings']);
        $source = $queries[0]['source'];
        self::assertNotNull($source);
        self::assertSame('find', $source['method']);
        self::assertSame(42, $source['line']);
        self::assertSame($queries[0]['fingerprint'], $queries[2]['fingerprint']);
        self::assertSame('SELECT `id` FROM `cms_rental` WHERE `id` = :id', $queries[0]['sql']);
        self::assertArrayNotHasKey('stack', $queries[0]);
        $html = (new ProfilerUi(new ProfilerTimeline()))->profile($profile, ProfilerLocale::En);
        self::assertStringContainsString('Suspected N+1', $html);
        self::assertStringContainsString('Repeated 3', $html);
        self::assertStringContainsString('RentalRepository.php:42', $html);
        self::assertStringContainsString('secret-1', $html);
        self::assertStringContainsString('WHERE `id` = &#039;secret-1&#039;', $html);
        self::assertStringContainsString('secret-3', json_encode($storedProfile, JSON_THROW_ON_ERROR));
    }

    /**
     * Substitutes positional and named bindings without changing quoted SQL or comments
     */
    public function testCompleteSqlSubstitutesBindingsOnlyAtRealPlaceholders(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->queryCompleted(
            "SELECT '?' AS marker FROM content WHERE id = ? AND title = :title OR fallback = :title -- ?",
            1.0,
            true,
            [42, 'title' => "Editor's pick"],
        );
        $context->completed(new HttpMetrics(2.0, 1024, 1, 1.0));
        $profile = $context->snapshot('GET', 200, null);
        $query = $profile->getQueries()[0];

        $completeSql = (new ProfilerUi(new ProfilerTimeline()))->completeSql(
            $query->getSql(),
            $query->getBindings(),
        );

        self::assertSame(
            "SELECT '?' AS marker FROM content WHERE id = 42 AND title = 'Editor''s pick' OR fallback = 'Editor''s pick' -- ?",
            $completeSql,
        );
        self::assertSame(
            "SELECT '?' AS marker FROM content WHERE id = ? AND title = :title OR fallback = :title -- ?",
            $query->getSql(),
        );
    }

    public function testBindingValuesKeepExecutionOrderAndScalarTypes(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->queryCompleted(
            'SELECT ?, ?, ?, ?, ?',
            1.0,
            true,
            ['cms_content_repeater_field', 42, 1.5, true, null],
        );
        $context->completed(new HttpMetrics(2.0, 1024, 1, 1.0));

        $storedProfile = ProfileStorageCodec::toArray($context->snapshot('GET', 200, null));
        $bindings = $storedProfile['queries'][0]['bindings'];

        self::assertSame([1, 2, 3, 4, 5], array_column($bindings, 'position'));
        self::assertSame(['string', 'int', 'float', 'bool', 'null'], array_column($bindings, 'type'));
        self::assertSame(['cms_content_repeater_field', 42, 1.5, true, null], array_column($bindings, 'value'));
        self::assertSame([null, null, null, null, null], array_column($bindings, 'name'));
        self::assertSame([null, null, null, null, null], array_column($bindings, 'unavailable_reason'));
    }

    public function testRawSqlPreservesInlineLiteralsWhileFingerprintNormalizesThem(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->queryCompleted(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1',
            1.0,
            true,
            ['cms_content_repeater_field'],
        );
        $context->queryCompleted(
            'SELECT 2 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 2',
            1.0,
            true,
            ['cms_content_other_field'],
        );
        $context->completed(new HttpMetrics(3.0, 1024, 2, 2.0));
        $queries = $context->snapshot('GET', 200, null)->getQueries();

        self::assertSame(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1',
            $queries[0]->getSql(),
        );
        self::assertSame($queries[0]->getFingerprint(), $queries[1]->getFingerprint());
        self::assertSame(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cms_content_repeater_field' LIMIT 1",
            (new ProfilerUi(new ProfilerTimeline()))->completeSql($queries[0]->getSql(), $queries[0]->getBindings()),
        );
    }

    /**
     * Explains placeholders whose values were not available as serializable bindings
     */
    public function testCompleteSqlExplainsUnavailableBindingValues(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->queryCompleted('SELECT ? AS value', 1.0, true, [new stdClass()]);
        $context->completed(new HttpMetrics(2.0, 1024, 1, 1.0));
        $query = $context->snapshot('GET', 200, null)->getQueries()[0];

        $completeSql = (new ProfilerUi(new ProfilerTimeline()))->completeSql(
            $query->getSql(),
            $query->getBindings(),
        );

        self::assertSame(
            'SELECT ? /* binding unavailable: The stdClass binding value was not converted to a scalar by the database layer. */ AS value',
            $completeSql,
        );
        self::assertSame(
            'SELECT ? /* binding unavailable: The database layer did not provide a binding value. */',
            (new ProfilerUi(new ProfilerTimeline()))->completeSql('SELECT ?', []),
        );
    }

    public function testCaptureFindsTheActualQueryCallerInEveryEnvironment(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $capture = new ProfilerCapture(
            $context,
            static function (): ProfileStore {
                throw new RuntimeException('unused');
            },
            static function (): ProfilerResponseDecorator {
                throw new RuntimeException('unused');
            },
            'prod',
        );
        $expectedLine = $this->recordQueryFromApplicationFrame($capture);
        $context->completed(new HttpMetrics(2.0, 1024, 1, 1.0));
        $query = $context->snapshot('GET', 200, null)->getQueries()[0];

        $source = $query->getSource();
        self::assertNotNull($source);
        self::assertSame(CaptureAndStoreTest::class, $source->getClass());
        self::assertSame('recordQueryFromApplicationFrame', $source->getMethod());
        self::assertSame(__FILE__, $source->getFile());
        self::assertSame($expectedLine, $source->getLine());
    }

    public function testHistoryPrunesByAgeAndCountAndNeverDeletesUnrelatedFiles(): void
    {
        $app = new TestApplication(config: new ProfilerConfig(maxProfiles: 2));
        try {
            $app->kernel->bootstrap();
            $store = $app->container->get(ProfileStore::class);
            $first = $this->sample(-10);
            $second = $this->sample(-5);
            $third = $this->sample();
            $expired = $this->sample(-3601);
            foreach ([$first, $second, $third, $expired] as $profile) {
                $store->save($profile);
            }
            $directory = $app->root . '/storage/writable/profiler';
            file_put_contents($directory . '/unrelated.json', 'keep');
            self::assertSame([$third->getId(), $second->getId()], array_map(static fn(ProfileSummary $profile): string => $profile->getId(), $store->history()));
            self::assertNull($store->find($expired->getId()));
            self::assertNull($store->find($first->getId()));
            self::assertNull($store->find('../../etc/passwd'));
            self::assertFileExists($directory . '/unrelated.json');
            $segments = glob($directory . '/profiles/*.ldjson');
            self::assertIsArray($segments);
            self::assertCount(1, $segments);
            self::assertSame(0600, fileperms($segments[0]) & 0777);
            self::assertSame(0700, fileperms($directory) & 0777);
        } finally {
            $app->close();
        }
    }

    public function testCursorHistoryReturnsOnlyTwentyFiveStableAnchoredSummaries(): void
    {
        $app = new TestApplication();
        try {
            $app->kernel->bootstrap();
            $store = $app->container->get(ProfileStore::class);
            for ($index = 0; $index < 30; ++$index) {
                $store->save($this->sample(-$index));
            }

            $firstPage = $store->historyPage(new ProfileHistoryQuery(new ProfileHistoryFilter()));
            self::assertCount(25, $firstPage->getProfiles());
            self::assertNull($firstPage->getPreviousCursor());
            self::assertNotNull($firstPage->getNextCursor());
            self::assertNotNull($firstPage->getAnchor());

            $secondPage = $store->historyPage(new ProfileHistoryQuery(
                filter: new ProfileHistoryFilter(),
                anchor: $firstPage->getAnchor(),
                before: $firstPage->getNextCursor(),
            ));
            self::assertCount(5, $secondPage->getProfiles());
            self::assertNotNull($secondPage->getPreviousCursor());
            self::assertNull($secondPage->getNextCursor());

            $store->save($this->sample(1));
            $returnedPage = $store->historyPage(new ProfileHistoryQuery(
                filter: new ProfileHistoryFilter(),
                anchor: $secondPage->getAnchor(),
                after: $secondPage->getPreviousCursor(),
            ));

            self::assertSame(
                array_map(static fn(ProfileSummary $summary): string => $summary->getId(), $firstPage->getProfiles()),
                array_map(static fn(ProfileSummary $summary): string => $summary->getId(), $returnedPage->getProfiles()),
            );
        } finally {
            $app->close();
        }
    }

    public function testStoredProfileRejectsMalformedBindingMetadata(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->queryCompleted('SELECT :token', 1.0, true, ['token' => 'secret-token']);
        $context->completed(new HttpMetrics(2.0, 1024, 1, 1.0));
        $profile = $context->snapshot('GET', 200, null);
        $data = ProfileStorageCodec::toArray($profile);
        $data['queries'][0]['bindings'][0]['type'] = 'resource';
        self::assertNull(ProfileStorageCodec::decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $profile->getDiagnostics()->getEnvironment(),
        ));
    }

    public function testOversizedProfileIsNotPublished(): void
    {
        $app = new TestApplication(config: new ProfilerConfig(maxProfileBytes: 50));
        try {
            $app->kernel->bootstrap();
            $store = $app->container->get(ProfileStore::class);
            try {
                $store->save($this->sample());
                self::fail('Oversized profile must be rejected');
            } catch (RuntimeException) {
                self::assertSame([], $store->history());
            }
        } finally {
            $app->close();
        }
    }

    public function testUnrelatedLegacyFilesAreIgnoredAndSymlinkTargetIsUntouched(): void
    {
        $app = new TestApplication();
        try {
            $app->kernel->bootstrap();
            $store = $app->container->get(ProfileStore::class);
            $store->history();
            $directory = $app->root . '/storage/writable/profiler';
            $profileDirectory = $directory . '/profiles';
            $outside = $app->root . '/outside.json';
            file_put_contents($outside, 'private');
            symlink($outside, $profileDirectory . '/' . str_repeat('a', 32) . '.json');
            file_put_contents($profileDirectory . '/' . str_repeat('b', 32) . '.json', '{invalid');
            $oversized = $profileDirectory . '/' . str_repeat('c', 32) . '.json';
            file_put_contents($oversized, str_repeat('x', (new ProfilerConfig())->maxProfileBytes() + 1));
            $corrupt = ProfileStorageCodec::toArray($this->sample());
            $corrupt['sql_count'] = 'invalid';
            file_put_contents($profileDirectory . '/' . $corrupt['id'] . '.json', json_encode($corrupt, JSON_THROW_ON_ERROR));
            self::assertSame([], $store->history());
            self::assertNull($store->find($corrupt['id']));
            self::assertSame('private', file_get_contents($outside));
            self::assertFileExists($oversized);
            self::assertNull(ProfileStorageCodec::decode('{"id":"bad"}', new CapturedEnvironment(null, null)));
        } finally {
            $app->close();
        }
    }

    public function testTimelineKeepsOverlapAndDoesNotInventAnEndForFailedAction(): void
    {
        $profile = $this->sample();
        $data = ProfileStorageCodec::toArray($profile);
        $data['marks'] = [
            ['name' => 'controller_action_started', 'elapsed_ms' => 3.0],
        ];
        $data['renderings'] = [
            ['order' => 1, 'template' => 'page', 'start_ms' => 5.0, 'elapsed_ms' => 2.0, 'completed' => false],
        ];
        $timeline = (new ProfilerTimeline())->intervals(ProfileStorageCodec::fromArray(
            $data,
            $profile->getDiagnostics()->getEnvironment(),
        ));
        self::assertSame('controller_action_started', $timeline[0]->getPhase());
        self::assertSame('render', $timeline[1]->getPhase());
        self::assertSame('page', $timeline[1]->getTemplate());
        self::assertNull($timeline[0]->getDuration());
        self::assertSame(3.0, $timeline[0]->getStart());
        self::assertSame(5.0, $timeline[1]->getStart());
        self::assertSame(2.0, $timeline[1]->getDuration());
    }

    public function testCurrentSnapshotRoundTripsWithoutLegacyMigration(): void
    {
        $original = $this->sample();
        $environment = $original->getDiagnostics()->getEnvironment();
        $data = ProfileStorageCodec::toArray($original);
        $profile = ProfileStorageCodec::decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $environment,
        );
        self::assertNotNull($profile);
        self::assertSame($data, ProfileStorageCodec::toArray($profile));

        $copy = ProfileStorageCodec::toArray($profile);
        $copy['id'] = str_repeat('f', 32);
        self::assertSame($data['id'], $profile->getId());

        unset($data['connection_ms'], $data['diagnostics']);
        $data['benchmark_ms'] = 0.5;
        $data['early_sql_count'] = 0;
        self::assertNull(ProfileStorageCodec::decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $environment,
        ));
    }

    public function testCorruptSnapshotTypesAndLimitsAreRejected(): void
    {
        $profile = $this->sample();
        $environment = $profile->getDiagnostics()->getEnvironment();
        $valid = ProfileStorageCodec::toArray($profile);
        self::assertNull(ProfileStorageCodec::decode('{invalid', $environment));

        $wrongType = $valid;
        $wrongType['duration_ms'] = '1.0';
        self::assertNull(ProfileStorageCodec::decode(json_encode($wrongType, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), $environment));

        $incomplete = $valid;
        unset($incomplete['diagnostics']);
        self::assertNull(ProfileStorageCodec::decode(json_encode($incomplete, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), $environment));

        $oversized = $valid;
        $oversized['diagnostics']['server'] = ['values' => ['long' => str_repeat('x', 161)], 'entries' => []];
        self::assertNull(ProfileStorageCodec::decode(json_encode($oversized, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), $environment));

        $unknownField = $valid;
        $unknownField['raw_uri'] = '/secret';
        $this->expectException(InvalidArgumentException::class);
        ProfileStorageCodec::fromArray($unknownField, $environment);
    }

    private function sample(int $ageSeconds = 0): Profile
    {
        $context = new ProfileContext(config: new ProfilerConfig(), fingerprintNormalizer: new SqlFingerprintNormalizer(), startedNs: hrtime(true));
        $context->completed(new HttpMetrics(durationMs: 1.0, phpPeakMemoryBytes: 1024, sqlCount: 0, sqlMs: 0.0));
        $profile = $context->snapshot('GET', 200, null);
        $data = ProfileStorageCodec::toArray($profile);
        $data['created_at'] += $ageSeconds * 1000000;

        return ProfileStorageCodec::fromArray(
            $data,
            $profile->getDiagnostics()->getEnvironment(),
        );
    }

    /**
     * Records a query through a real caller frame and returns its call-site line
     */
    private function recordQueryFromApplicationFrame(ProfilerCapture $capture): int
    {
        $line = __LINE__ + 1;
        $capture->queryCompleted('SELECT :token', 1.0, true, ['token' => 'secret-token']);

        return $line;
    }
}
