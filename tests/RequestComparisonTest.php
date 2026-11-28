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

use Lemonade\Framework\Observability\Http\HttpMetrics;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\History\ProfileSummary;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeline;
use Lemonade\Profiler\Profile;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\Segment\ProfileRecordLocation;
use Lemonade\Profiler\Storage\Serialization\ProfileEnvironmentStorageCodec;
use Lemonade\Profiler\Storage\Serialization\ProfileStorageCodec;
use PHPUnit\Framework\TestCase;

final class RequestComparisonTest extends TestCase
{
    public function testOnlyEarlierCompletedProfilesOfTheSameNamedRouteAndMethodAreCompared(): void
    {
        $current = $this->profile(10, 100, duration: 12.0, sqlCount: 8, sqlMs: 4.0);
        $history = $this->summaries([
            $this->profile(1, 10, duration: 8.0, sqlCount: 2, sqlMs: 1.0),
            $this->profile(2, 20, duration: 9.0, sqlCount: 3, sqlMs: 2.0),
            $this->profile(3, 30, duration: 10.0, sqlCount: 4, sqlMs: 3.0),
            $this->profile(4, 40, duration: 11.0, sqlCount: 5, sqlMs: 4.0),
            $this->profile(5, 50, duration: 12.0, sqlCount: 6, sqlMs: 5.0),
            $this->profile(6, 60, route: 'other.route', duration: 100.0),
            $this->profile(7, 70, method: 'POST', duration: 100.0),
            $this->profile(8, 110, duration: 100.0),
            $this->profile(9, 80, status: null, duration: 100.0),
            $this->profile(13, 85, status: 0, duration: 100.0),
            $current,
        ]);

        $comparison = $this->ui()->compare($current, $history);
        self::assertNotNull($comparison);
        self::assertSame(5, $comparison->getCount());
        self::assertSame(10.0, $comparison->getAverageDurationMs());
        self::assertEqualsWithDelta(20.0, $comparison->getDurationPercent(), 0.000001);
        self::assertSame(4.0, $comparison->getAverageSqlCount());
        self::assertSame(4.0, $comparison->getSqlDifference());
        self::assertSame(3.0, $comparison->getAverageSqlMs());
    }

    public function testAtLeastFiveAvailableSamplesAreRequiredAndRoutePathIsNotAReplacement(): void
    {
        $current = $this->profile(10, 100);
        $previousProfiles = [];
        for ($index = 1; $index <= 5; ++$index) {
            $previousProfiles[] = $this->profile($index, $index);
        }
        $previous = $this->summaries($previousProfiles);

        self::assertNull($this->ui()->compare($current, []));
        self::assertNull($this->ui()->compare($current, array_slice($previous, 0, 4)));
        $comparison = $this->ui()->compare($current, $previous);
        self::assertNotNull($comparison);
        self::assertSame(5, $comparison->getCount());

        $unnamed = $this->profile(11, 100, route: null);
        $unnamedHistory = $this->summaries(array_map(
            fn(Profile $profile): Profile => $this->withRoute($profile, null),
            $previousProfiles,
        ));
        self::assertNull($this->ui()->compare($unnamed, $unnamedHistory));
        self::assertNull($this->ui()->compare($this->profile(12, 100, status: null), $previous));
    }

    public function testFasterSlowerAndUnchangedDurationsUseTheArithmeticAverage(): void
    {
        $previousProfiles = [];
        for ($index = 1; $index <= 5; ++$index) {
            $previousProfiles[] = $this->profile($index, $index, duration: 10.0, sqlCount: 6, sqlMs: 2.0);
        }
        $previous = $this->summaries($previousProfiles);

        $faster = $this->ui()->compare($this->profile(10, 100, duration: 8.0, sqlCount: 4), $previous);
        $slower = $this->ui()->compare($this->profile(11, 100, duration: 12.0, sqlCount: 8), $previous);
        self::assertNotNull($faster);
        self::assertNotNull($slower);
        self::assertSame(-20.0, $faster->getDurationPercent());
        self::assertSame(20.0, $slower->getDurationPercent());
        self::assertSame(-2.0, $faster->getSqlDifference());
        self::assertSame(2.0, $slower->getSqlDifference());
        $unchanged = $this->ui()->compare($this->profile(12, 100, duration: 10.0, sqlCount: 6), $previous);
        self::assertNotNull($unchanged);
        self::assertSame(0.0, $unchanged->getDurationPercent());
        self::assertSame(0.0, $unchanged->getSqlDifference());
        self::assertSame(2.0, $unchanged->getAverageSqlMs());
    }

    public function testZeroReferenceAverageNeverProducesAPercentage(): void
    {
        $previousProfiles = [];
        for ($index = 1; $index <= 5; ++$index) {
            $previousProfiles[] = $this->profile($index, $index, duration: 0.0, sqlCount: 0, sqlMs: 0.0);
        }
        $previous = $this->summaries($previousProfiles);

        $increase = $this->ui()->compare($this->profile(10, 100, duration: 1.0, sqlCount: 3, sqlMs: 0.5), $previous);
        self::assertNotNull($increase);
        self::assertNull($increase->getDurationPercent());
        self::assertSame(0.0, $increase->getAverageDurationMs());
        self::assertSame(3.0, $increase->getSqlDifference());
        self::assertSame(0.0, $increase->getAverageSqlMs());

        $zero = $this->ui()->compare($this->profile(11, 100, duration: 0.0, sqlCount: 0), $previous);
        self::assertNotNull($zero);
        self::assertNull($zero->getDurationPercent());
        self::assertSame(0.0, $zero->getSqlDifference());
        self::assertSame('0', $this->ui()->queryAverage(0.0));
        self::assertSame('<0.01', $this->ui()->queryAverage(0.001));
    }

    public function testInvalidOrMissingMetricsCannotEnterTheAvailableHistory(): void
    {
        $profile = $this->profile(1, 1);
        $environment = $profile->getDiagnostics()->getEnvironment();
        $valid = ProfileStorageCodec::toArray($profile);
        foreach (['duration_ms' => 'not measured', 'sql_count' => null, 'sql_ms' => 'not measured'] as $name => $invalid) {
            $corrupt = $valid;
            $corrupt[$name] = $invalid;
            self::assertNull(ProfileStorageCodec::decode(
                json_encode($corrupt, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                $environment,
            ));
        }
        $missing = $valid;
        unset($missing['duration_ms']);
        self::assertNull(ProfileStorageCodec::decode(json_encode($missing, JSON_THROW_ON_ERROR), $environment));
        self::assertNull($this->ui()->compare(
            $this->profile(10, 100),
            $this->summaries([$this->profile(2, 2)]),
        ));
    }

    private function ui(): ProfilerUi
    {
        return new ProfilerUi(new ProfilerTimeline());
    }

    private function withRoute(Profile $profile, ?string $route): Profile
    {
        $data = ProfileStorageCodec::toArray($profile);
        $data['route'] = $route;

        return ProfileStorageCodec::fromArray(
            $data,
            $profile->getDiagnostics()->getEnvironment(),
        );
    }

    private function profile(
        int $id,
        int $createdAt,
        ?string $route = 'fixture.page',
        string $method = 'GET',
        ?int $status = 200,
        float $duration = 10.0,
        int $sqlCount = 0,
        float $sqlMs = 0.0,
    ): Profile {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->completed(new HttpMetrics($duration, 1024, $sqlCount, $sqlMs));
        $profile = $context->snapshot($method, $status, null);
        $data = ProfileStorageCodec::toArray($profile);
        $data['id'] = str_pad(dechex($id), 32, '0', STR_PAD_LEFT);
        $data['created_at'] = $createdAt;
        $data['route'] = $route;
        $data['path'] = '/page/{id}';
        return ProfileStorageCodec::fromArray(
            $data,
            $profile->getDiagnostics()->getEnvironment(),
        );
    }

    /**
     * Projects complete profiles into lightweight comparison summaries
     *
     * @param list<Profile> $profiles
     * @return list<ProfileSummary>
     */
    private function summaries(array $profiles): array
    {
        return array_map(
            static fn(Profile $profile): ProfileSummary => ProfileSummary::fromProfile(
                $profile,
                ProfileEnvironmentStorageCodec::id($profile->getDiagnostics()->getEnvironment()),
                new ProfileRecordLocation('0000000001', 0, 1),
            ),
            $profiles,
        );
    }
}
