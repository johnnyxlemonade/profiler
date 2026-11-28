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

use Composer\InstalledVersions;
use Lemonade\Framework\Observability\Http\HttpMetrics;
use Lemonade\Profiler\Capture\Metadata\CapturedMetadataEntry;
use Lemonade\Profiler\Capture\Metadata\CapturedMetadataValue;
use Lemonade\Profiler\Capture\Metadata\ComposerMetadata;
use Lemonade\Profiler\Capture\Metadata\ServerMetadata;
use Lemonade\Profiler\Capture\Metadata\SessionMetadata;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeline;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\Serialization\ProfileEnvironmentStorageCodec;
use Lemonade\Profiler\Storage\Serialization\ProfileStorageCodec;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class RuntimeMetadataTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNativeSessionObservationDoesNotStartCloseOrExposeSession(): void
    {
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame('inactive', SessionMetadata::capture()->getStatus());
        self::assertNull(SessionMetadata::capture()->getItems());
        self::assertSame(PHP_SESSION_NONE, session_status());
        session_start(['use_cookies' => false, 'cache_limiter' => '']);
        $_SESSION = ['secret-key' => 'secret-value'];
        $id = session_id();
        self::assertIsString($id);
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->captureSession();
        self::assertSame(PHP_SESSION_ACTIVE, session_status());
        self::assertSame($id, session_id());
        self::assertSame(['secret-key' => 'secret-value'], $_SESSION);
        session_write_close();
        $context->completed(new HttpMetrics(1.0, 1024, 0, 0.0));
        $profile = $context->snapshot('GET', 200, null);
        $diagnostics = $profile->getDiagnostics()->getSections();
        self::assertNotEmpty($diagnostics);
        self::assertInstanceOf(SessionMetadata::class, $diagnostics['session']);
        self::assertContainsOnlyInstancesOf(CapturedMetadataValue::class, $diagnostics['session']->getValues());
        $sessionMetadata = $profile->getDiagnostics()->getSession();
        self::assertNotNull($sessionMetadata);
        self::assertSame('active', $sessionMetadata->getStatus());
        self::assertSame('1', $sessionMetadata->getItems());
        $json = json_encode(ProfileStorageCodec::toArray($profile), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        self::assertStringNotContainsString($id, $json);
        self::assertStringNotContainsString('secret-', $json);
        $decoded = ProfileStorageCodec::decode($json, $profile->getDiagnostics()->getEnvironment());
        self::assertNotNull($decoded);
        self::assertInstanceOf(SessionMetadata::class, $decoded->getDiagnostics()->getSession());
        self::assertSame('inactive', SessionMetadata::capture()->getStatus());
    }

    public function testFrameworkSessionIsObservedWithoutReadingOrChangingIt(): void
    {
        $session = $this->createMock(\Lemonade\Framework\Session\Contract\SessionInterface::class);
        $session->expects(self::once())->method('started')->willReturn(true);
        foreach (['start', 'has', 'get', 'set', 'remove', 'clear', 'destroy', 'regenerate'] as $method) {
            $session->expects(self::never())->method($method);
        }
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->observeSession($session);
        $context->captureSession();
        $context->completed(new HttpMetrics(1.0, 1024, 0, 0.0));
        $sessionMetadata = $context->snapshot('GET', 200, null)->getDiagnostics()->getSession();
        self::assertNotNull($sessionMetadata);
        self::assertSame('active', $sessionMetadata->getStatus());
        self::assertNull($sessionMetadata->getItems());
    }

    public function testRuntimeUsesBoundedInstalledMetadataWithoutServerSecrets(): void
    {
        $server = ServerMetadata::capture('dev', 'nginx/1.26.3 secret-host /private/path');
        self::assertSame('nginx/1.26.3', $server->getWebServer());
        self::assertSame(PHP_VERSION, $server->getPhpVersion());
        self::assertSame(PHP_SAPI, $server->getPhpSapi());
        self::assertNotEmpty($server->getEntries());
        self::assertContainsOnlyInstancesOf(CapturedMetadataEntry::class, $server->getEntries());
        foreach ($server->getValues() as $value) {
            self::assertStringNotContainsString('secret-host', $value->getValue() ?? '');
            self::assertStringNotContainsString(dirname(__DIR__), $value->getValue() ?? '');
        }
        $composer = ComposerMetadata::capture();
        self::assertSame(InstalledVersions::getRootPackage()['name'], $composer->getApplication());
        self::assertLessThanOrEqual(500, count($composer->getEntries()));
        foreach ($composer->getEntries() as $entry) {
            self::assertSame(InstalledVersions::getPrettyVersion($entry->getName()), $entry->getVersion());
            self::assertStringNotContainsString(dirname(__DIR__), $entry->getName());
            self::assertStringNotContainsString(dirname(__DIR__), $entry->getVersion() ?? '');
        }
    }

    public function testComposerClassifiesOnlyAgainstTheVerifiedApplicationRoot(): void
    {
        $classified = ComposerMetadata::capture(dirname(__DIR__));
        self::assertSame('available', $classified->getDependencyClassification());
        $byName = [];
        foreach ($classified->getEntries() as $entry) {
            $byName[$entry->getName()] = $entry->getDependency();
        }
        self::assertSame('direct', $byName['johnnyxlemonade/framework']);
        self::assertSame('development', $byName['phpunit/phpunit']);
        self::assertSame('transitive', $byName['psr/container']);

        $unverified = ComposerMetadata::capture(sys_get_temp_dir());
        self::assertNull($unverified->getDependencyClassification());
        foreach ($unverified->getEntries() as $entry) {
            self::assertNull($entry->getDependency());
        }
    }

    public function testMissingAndUnsafeServerValuesRemainUnavailable(): void
    {
        $server = ServerMetadata::capture(str_repeat('x', 161), 'internal-host /private/path');
        self::assertNull($server->getEnvironment());
        self::assertNull($server->getWebServer());
        self::assertLessThanOrEqual(256, count($server->getEntries()));
        self::assertNull(ServerMetadata::capture("dev\nSECRET=value")->getEnvironment());
        self::assertNull(ServerMetadata::capture('/private/path')->getEnvironment());

        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->completed(new HttpMetrics(1.0, 1024, 0, 0.0));
        $toolbar = (new ProfilerUi(new ProfilerTimeline()))->toolbarData($context->snapshot('GET', 200, null));
        self::assertSame([
            'php_version', 'php_sapi', 'memory_limit', 'max_execution_time', 'timezone',
            'web_server', 'os', 'environment', 'framework_version',
        ], array_keys($toolbar['server']));
        self::assertSame(array_fill(0, 9, null), array_values($toolbar['server']));
    }

    public function testStoredDiagnosticsRejectInvalidKeysValuesAndLimits(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->captureSession();
        $context->captureRuntime('dev');
        $context->completed(new HttpMetrics(1.0, 1024, 0, 0.0));
        $profile = $context->snapshot('GET', 200, null);
        $data = ProfileStorageCodec::toArray($profile);
        $environment = $profile->getDiagnostics()->getEnvironment();
        $environmentData = ProfileEnvironmentStorageCodec::toArray($environment);

        $unknownValue = $environmentData;
        $unknownValue['composer']['values']['composer_version'] = '2.9.0';

        $missingValue = $environmentData;
        unset($missingValue['server']['values']['php_version']);

        $wrongType = $environmentData;
        $wrongType['server']['values']['php_version'] = ['nested'];

        $oversizedValue = $environmentData;
        $oversizedValue['server']['values']['php_version'] = str_repeat('x', 161);

        $tooManyEntries = $environmentData;
        $tooManyEntries['composer']['entries'] = array_fill(
            0,
            501,
            ['name' => 'package', 'version' => null, 'dependency' => null],
        );

        $unknownEntryField = $environmentData;
        $unknownEntryField['composer']['entries'] = [[
            'name' => 'package',
            'version' => null,
            'dependency' => null,
            'path' => '/private/path',
        ]];

        $invalidDependency = $environmentData;
        $invalidDependency['composer']['entries'] = [[
            'name' => 'package',
            'version' => null,
            'dependency' => 'legacy',
        ]];

        foreach ([
            $unknownValue,
            $missingValue,
            $wrongType,
            $oversizedValue,
            $tooManyEntries,
            $unknownEntryField,
            $invalidDependency,
        ] as $invalidSnapshot) {
            self::assertNull(ProfileEnvironmentStorageCodec::decode(
                json_encode($invalidSnapshot, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            ));
        }

        $sessionEntry = $data;
        $sessionEntry['diagnostics']['session']['entries'] = [[
            'name' => 'unexpected',
            'version' => null,
            'dependency' => null,
        ]];
        self::assertNull(ProfileStorageCodec::decode(
            json_encode($sessionEntry, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $environment,
        ));
    }

    public function testInvalidDiagnosticsAreRejected(): void
    {
        $context = new ProfileContext(new ProfilerConfig(), new SqlFingerprintNormalizer(), hrtime(true));
        $context->completed(new HttpMetrics(1.0, 1024, 0, 0.0));
        $profile = $context->snapshot('GET', 200, null);
        $environment = $profile->getDiagnostics()->getEnvironment();
        $data = ProfileStorageCodec::toArray($profile);
        self::assertNotNull(ProfileStorageCodec::decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $environment,
        ));
        $data['diagnostics'] = ['legacy' => ['values' => [], 'entries' => []]];
        self::assertNull(ProfileStorageCodec::decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $environment,
        ));
    }
}
