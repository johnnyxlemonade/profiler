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

use Lemonade\Framework\Core\Context\Environment;
use Lemonade\Framework\Observability\Http\Internal\HttpInstrumentation;
use Lemonade\Profiler\Capture\Query\CapturedQuery;
use Lemonade\Profiler\Http\ProfilerMiddleware;
use Lemonade\Profiler\Http\ProfilerRequestHandler;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\ProfileStore;
use Lemonade\Profiler\Storage\Serialization\ProfileStorageCodec;
use Lemonade\Profiler\Tests\Support\TestApplication;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

final class KernelIntegrationTest extends TestCase
{
    private ?TestApplication $app = null;

    protected function tearDown(): void
    {
        $this->app?->close();
        $this->app = null;
    }

    private function app(): TestApplication
    {
        return $this->app ??= new TestApplication();
    }

    public function testRealKernelCapturesSqlDiagnosticsWithoutRequestSecrets(): void
    {
        $request = (new ServerRequest('GET', '/page/secret-route?token=secret-query', [
            'Authorization' => 'Bearer secret-auth',
            'Cookie' => 'session=secret-cookie',
        ], 'secret-body'))->withParsedBody(['password' => 'secret-form']);
        $first = $this->app()->kernel->run($request);
        $second = $this->app()->kernel->run(new ServerRequest('GET', '/page/second'));
        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $second->getStatusCode());
        self::assertNotSame($first->getHeaderLine('X-Lemonade-Profiler'), $second->getHeaderLine('X-Lemonade-Profiler'));
        $store = $this->app()->container->get(ProfileStore::class);
        $summaries = $store->history();
        self::assertCount(2, $summaries);
        $storage = $this->app()->root . '/storage/writable/profiler';
        $historyLines = file($storage . '/history.ldjson', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($historyLines);
        self::assertCount(2, $historyLines);
        foreach ($historyLines as $historyLine) {
            self::assertIsArray(json_decode($historyLine, true, 16, JSON_THROW_ON_ERROR));
        }
        $environmentFiles = glob($storage . '/environments/*.json');
        self::assertIsArray($environmentFiles);
        self::assertCount(1, $environmentFiles);
        $environmentData = json_decode((string) file_get_contents($environmentFiles[0]), true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($environmentData);
        self::assertArrayHasKey('server', $environmentData);
        self::assertArrayHasKey('composer', $environmentData);
        $profileSegments = glob($storage . '/profiles/*.ldjson');
        self::assertIsArray($profileSegments);
        self::assertCount(1, $profileSegments);
        $profileLines = file($profileSegments[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($profileLines);
        self::assertCount(2, $profileLines);
        foreach ($summaries as $summary) {
            $profile = $store->find($summary->getId());
            self::assertNotNull($profile);
            $storedProfile = ProfileStorageCodec::toArray($profile);
            $diagnostics = $profile->getDiagnostics()->getSections();
            self::assertNotEmpty($diagnostics);
            self::assertArrayHasKey('session', $diagnostics);
            self::assertSame(PHP_VERSION, $profile->getDiagnostics()->getServer()?->getPhpVersion());
            self::assertNotEmpty($diagnostics['composer']->getEntries());
            self::assertSame(2, $storedProfile['sql_count']);
            self::assertCount(2, $storedProfile['queries']);
            self::assertCount(1, $storedProfile['renderings']);
            self::assertSame('page', $storedProfile['renderings'][0]['template']);
            self::assertTrue($storedProfile['renderings'][0]['completed']);
            self::assertSame('fixture.page', $storedProfile['route']);
            self::assertSame('/page/{id}', $storedProfile['path']);
            self::assertGreaterThan(0, $storedProfile['duration_ms']);
            self::assertGreaterThan(0, $storedProfile['peak_bytes']);
            $segment = file_get_contents(sprintf(
                '%s/profiles/%s.ldjson',
                $storage,
                $summary->getRecordLocation()->getSegment(),
            ));
            self::assertIsString($segment);
            $json = substr(
                $segment,
                $summary->getRecordLocation()->getOffset(),
                $summary->getRecordLocation()->getLength(),
            );
            $profileData = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            self::assertIsArray($profileData);
            self::assertSame(['session'], array_keys($profileData['diagnostics']));
            self::assertSame($summary->getEnvironmentId(), $profileData['environment_id']);
            self::assertStringContainsString('secret-binding', $json);
            self::assertStringContainsString('secret-literal', $json);
            foreach (['secret-auth', 'secret-cookie', 'secret-query', 'secret-body', 'secret-form', 'secret-template'] as $requestSecret) {
                self::assertStringNotContainsString($requestSecret, $json);
            }
            self::assertSame([[
                'position' => 1,
                'name' => 'value',
                'type' => 'string',
                'value' => 'secret-binding',
                'unavailable_reason' => null,
            ]], $storedProfile['queries'][0]['bindings']);
            $source = $profile->getQueries()[0]->getSource();
            self::assertNotNull($source);
            self::assertSame('page', $source->getMethod());
        }
        self::assertNull($this->app()->container->get(HttpInstrumentation::class)->observer());
    }

    public function testToolbarMetadataUsesStoredTotalsAndContainsNoRequestSecrets(): void
    {
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/secret-id?token=secret-token'));
        $store = $this->app()->container->get(ProfileStore::class);
        $summary = $store->history()[0];
        $profile = $store->find($summary->getId());
        self::assertNotNull($profile);
        $json = rawurldecode($response->getHeaderLine('X-Lemonade-Profiler-Metrics'));
        $metadata = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($metadata);
        self::assertSame(['id', 'method', 'status', 'route', 'path', 'duration_ms', 'peak_bytes', 'sql_count', 'sql_ms'], array_keys($metadata));
        $storedProfile = ProfileStorageCodec::toArray($profile);
        foreach ($metadata as $key => $value) {
            self::assertEquals($storedProfile[$key], $value);
        }
        self::assertStringNotContainsString('secret-', $json);
        self::assertFalse($response->hasHeader('X-Lemonade-Time-Ms'));
        $toolbar = $this->app()->container->get(ProfilerUi::class)->toolbarData($profile);
        $serverMetadata = $profile->getDiagnostics()->getServer();
        self::assertNotNull($serverMetadata);
        self::assertSame($serverMetadata->getPhpVersion(), $toolbar['server']['php_version']);
        self::assertSame($serverMetadata->getWebServer(), $toolbar['server']['web_server']);
        self::assertCount(9, $toolbar['server']);
        self::assertArrayNotHasKey('diagnostics', $toolbar);
        $durations = array_map(
            static fn(CapturedQuery $query): float => $query->getElapsedMs(),
            $profile->getQueries(),
        );
        self::assertNotEmpty($durations);
        self::assertSame(max(0.0, ...$durations), $toolbar['longest']['elapsed_ms']);
        self::assertContains($toolbar['longest']['sql'], [
            "SELECT 'secret-binding' AS value",
            "SELECT 'secret-literal' AS value",
        ]);
    }

    public function testDisabledProfilerDoesNotCreateQueryCaptureOrTraceStorage(): void
    {
        $app = new TestApplication(
            config: new ProfilerConfig(enabled: false),
            earlyObserver: true,
        );

        try {
            $response = $app->kernel->run(new ServerRequest('GET', '/page/disabled'));

            self::assertSame(200, $response->getStatusCode());
            self::assertFalse($response->hasHeader('X-Lemonade-Profiler'));
            self::assertNull($app->container->get(HttpInstrumentation::class)->observer());
            self::assertDirectoryDoesNotExist($app->root . '/storage/writable/profiler');
        } finally {
            $app->close();
        }
    }

    public function testHeadersAndProfilerShareTotalsIncludingBootstrapAndMiddlewareUnwind(): void
    {
        $this->app()->kernel->framework()->config(
            \Lemonade\Framework\Observability\Http\Config\HttpDiagnosticsConfigDefinition::create()->enabled(),
        );
        $this->app()->container->scoped(ProfilerLateSqlMiddleware::class, ProfilerLateSqlMiddleware::class);
        $this->app()->kernel->framework()->middleware(static function (\Lemonade\Framework\Http\Middleware\MiddlewareStack $stack): void {
            $stack->prepend(ProfilerLateSqlMiddleware::class);
        });
        file_put_contents($this->app()->root . '/app/Config/Providers.yaml', <<<'PROVIDERS'
module: providers
config:
  providers:
    - Lemonade\Profiler\ProfilerServiceProvider
    - Lemonade\Profiler\Tests\ProfilerBootstrapSqlProvider
PROVIDERS);
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/shared'));
        self::assertSame(200, $response->getStatusCode());
        $store = $this->app()->container->get(ProfileStore::class);
        $summaries = $store->history();
        self::assertCount(1, $summaries);
        $profile = $store->find($summaries[0]->getId());
        self::assertNotNull($profile);
        $data = ProfileStorageCodec::toArray($profile);
        self::assertSame(4, $data['sql_count']);
        self::assertCount(4, $data['queries']);
        self::assertSame(array_sum(array_column($data['queries'], 'elapsed_ms')), $data['sql_ms']);
        self::assertSame(number_format($data['duration_ms'], 3, '.', ''), $response->getHeaderLine('X-Lemonade-Time-Ms'));
        self::assertSame(number_format($data['sql_ms'], 3, '.', ''), $response->getHeaderLine('X-Lemonade-SQL-Time-Ms'));
        self::assertSame((string) $data['sql_count'], $response->getHeaderLine('X-Lemonade-SQL-Count'));
        self::assertSame((string) $data['peak_bytes'], $response->getHeaderLine('X-Lemonade-PHP-Peak-Bytes'));
        $marks = array_column($data['marks'], 'name');
        self::assertContains('request_started', $marks);
        self::assertNotContains('configuration_loaded', $marks);
        self::assertContains('providers_booted', $marks);
        self::assertContains('controller_action_finished', $marks);
        self::assertGreaterThan(0.0, $data['connection_ms']);
    }

    public function testHealthBeforeBootstrapAndMissingRouteAreProfiled(): void
    {
        $health = $this->app()->kernel->run(new ServerRequest('GET', '/api/framework/health'));
        self::assertSame(200, $health->getStatusCode());
        self::assertTrue($health->hasHeader('X-Lemonade-Profiler'));
        $missing = $this->app()->kernel->run(new ServerRequest('GET', '/missing'));
        self::assertSame(404, $missing->getStatusCode());
        $store = $this->app()->container->get(ProfileStore::class);
        $summaries = $store->history();
        self::assertCount(2, $summaries);
        $snapshots = [];
        foreach ($summaries as $summary) {
            $profile = $store->find($summary->getId());
            self::assertNotNull($profile);
            $snapshots[] = ProfileStorageCodec::toArray($profile);
        }
        self::assertSame([404, 200], array_column($snapshots, 'status'));
        self::assertSame([0, 0], array_column($snapshots, 'sql_count'));
        self::assertNotContains('bootstrap_started', array_column($snapshots[1]['marks'], 'name'));
    }

    public function testProfilerResourcesDoNotCreateProfiles(): void
    {
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/1'));
        $detail = $response->getHeaderLine('X-Lemonade-Profiler');
        $resources = [
            '/_lemonade/profiler' => 'text/html; charset=utf-8',
            $detail => 'text/html; charset=utf-8',
            '/_lemonade/profiler/assets/profiler.css' => 'text/css; charset=utf-8',
            '/_lemonade/profiler/assets/toolbar.css' => 'text/css; charset=utf-8',
            '/_lemonade/profiler/assets/symbol.svg' => 'image/svg+xml',
        ];
        foreach (['toolbar.js', 'profiler-toolbar.js', 'request-monitor.js', 'profiler-theme.js', 'history-controls.js', 'icons.js', 'format.js'] as $name) {
            $resources['/_lemonade/profiler/assets/' . $name] = 'text/javascript; charset=utf-8';
        }
        foreach ($resources as $path => $type) {
            $resource = $this->app()->kernel->run(new ServerRequest('GET', $path));
            self::assertSame(200, $resource->getStatusCode());
            self::assertSame($type, $resource->getHeaderLine('Content-Type'));
            self::assertSame('no-store', $resource->getHeaderLine('Cache-Control'));
            self::assertSame('no-referrer', $resource->getHeaderLine('Referrer-Policy'));
            self::assertSame('nosniff', $resource->getHeaderLine('X-Content-Type-Options'));
            self::assertNotSame('', $resource->getHeaderLine('Content-Security-Policy'));
            self::assertStringContainsString("img-src 'self'", $resource->getHeaderLine('Content-Security-Policy'));
            if ($path === '/_lemonade/profiler') {
                self::assertStringContainsString("script-src 'self'", $resource->getHeaderLine('Content-Security-Policy'));
                self::assertStringContainsString("form-action 'self'", $resource->getHeaderLine('Content-Security-Policy'));
            }
            if ($path === $detail) {
                self::assertStringContainsString("script-src 'self'", $resource->getHeaderLine('Content-Security-Policy'));
                self::assertStringContainsString("form-action 'none'", $resource->getHeaderLine('Content-Security-Policy'));
            }
            self::assertFalse($resource->hasHeader('X-Lemonade-Profiler'));
            if (str_contains($path, '/assets/')) {
                $name = basename($path);
                $directory = str_ends_with($name, '.css') ? 'css' : (str_ends_with($name, '.svg') ? 'brand' : 'js');
                self::assertSame(
                    file_get_contents(dirname(__DIR__) . '/resources/assets/' . $directory . '/' . $name),
                    (string) $resource->getBody(),
                );
            }
        }
        $head = $this->app()->kernel->run(new ServerRequest('HEAD', '/_lemonade/profiler/assets/toolbar.js'));
        self::assertSame(200, $head->getStatusCode());
        self::assertSame('', (string) $head->getBody());
        self::assertSame('text/javascript; charset=utf-8', $head->getHeaderLine('Content-Type'));
        self::assertCount(1, $this->app()->container->get(ProfileStore::class)->history());
        $methodNotAllowed = $this->app()->kernel->run(new ServerRequest('POST', '/_lemonade/profiler'));
        self::assertSame(405, $methodNotAllowed->getStatusCode());
        self::assertSame('GET, HEAD', $methodNotAllowed->getHeaderLine('Allow'));
        self::assertSame(404, $this->app()->kernel->run(new ServerRequest('GET', '/_lemonade/profiler/request/invalid'))->getStatusCode());
        foreach (['unknown.js', '../i18n/en.json', '%2e%2e/i18n/en.json', 'js/toolbar.js', 'toolbar.js/extra', 'toolbar.js%00'] as $name) {
            $resource = $this->app()->kernel->run(new ServerRequest('GET', '/_lemonade/profiler/assets/' . $name));
            self::assertSame(404, $resource->getStatusCode());
        }
    }

    public function testPresentationFailureIsNotReportedAsStorageFailure(): void
    {
        $this->app()->kernel->bootstrap();
        $failure = new RuntimeException('Presentation failed');
        $calls = 0;
        $streams = self::createStub(StreamFactoryInterface::class);
        $streams->method('createStream')->willReturnCallback(static function (string $content) use (&$calls, $failure): StreamInterface {
            if (++$calls === 1) {
                throw $failure;
            }

            return (new Psr17Factory())->createStream($content);
        });
        $handler = new ProfilerRequestHandler(
            config: $this->app()->container->get(ProfilerConfig::class),
            store: $this->app()->container->get(ProfileStore::class),
            ui: $this->app()->container->get(ProfilerUi::class),
            assets: $this->app()->container->get(\Lemonade\Profiler\Presentation\Asset\ProfilerAssets::class),
            responses: $this->app()->container->get(ResponseFactoryInterface::class),
            streams: $streams,
        );
        $middleware = new ProfilerMiddleware(
            config: $this->app()->container->get(ProfilerConfig::class),
            profiler: static fn(): ProfilerRequestHandler => $handler,
        );

        $response = $middleware->process(
            new ServerRequest('GET', '/_lemonade/profiler'),
            self::createStub(RequestHandlerInterface::class),
        );
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('Profiler is unavailable', (string) $response->getBody());
        self::assertSame(1, $calls);
    }

    public function testHandledExceptionKeepsItsStatusAndDoesNotLeakIntoNextRequest(): void
    {
        $error = $this->app()->kernel->run(new ServerRequest('GET', '/error'));
        self::assertSame(500, $error->getStatusCode());
        $this->app()->kernel->run(new ServerRequest('GET', '/page/clean'));
        $store = $this->app()->container->get(ProfileStore::class);
        $summaries = $store->history();
        $snapshots = [];
        foreach ($summaries as $summary) {
            $profile = $store->find($summary->getId());
            self::assertNotNull($profile);
            $snapshots[] = ProfileStorageCodec::toArray($profile);
        }
        self::assertSame([2, 1], array_column($snapshots, 'sql_count'));
        self::assertStringNotContainsString('secret-exception', json_encode($snapshots, JSON_THROW_ON_ERROR));
    }

    public function testEnabledProfilerWorksInDevelopmentAndProductionWithEitherDebugMode(): void
    {
        foreach ([Environment::Development, Environment::Production] as $environment) {
            foreach ([false, true] as $debug) {
                foreach ([false, true] as $earlyObserver) {
                    $application = new TestApplication($environment, debug: $debug, earlyObserver: $earlyObserver);
                    try {
                        $response = $application->kernel->run(new ServerRequest('GET', '/page/1'));
                        self::assertSame(200, $response->getStatusCode());
                        self::assertTrue($application->container->isBound(ProfilerMiddleware::class));
                        self::assertTrue($response->hasHeader('X-Lemonade-Profiler'));
                        self::assertTrue($response->hasHeader('X-Lemonade-Profiler-Metrics'));
                        self::assertStringContainsString('data-lemonade-profile=', (string) $response->getBody());
                        self::assertCount(1, $application->container->get(ProfileStore::class)->history());
                        self::assertSame(200, $application->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
                        self::assertSame(200, $application->kernel->run(new ServerRequest('GET', $response->getHeaderLine('X-Lemonade-Profiler')))->getStatusCode());
                        self::assertNull($application->container->get(HttpInstrumentation::class)->observer());
                    } finally {
                        $application->close();
                    }
                }
            }
        }
    }

    public function testYamlProviderAloneCapturesAndServesHistory(): void
    {
        $application = new TestApplication(earlyObserver: false);
        try {
            $response = $application->kernel->run(new ServerRequest('GET', '/page/1'));
            self::assertSame(200, $response->getStatusCode());
            self::assertTrue($response->hasHeader('X-Lemonade-Profiler'));
            self::assertNull($application->container->get(HttpInstrumentation::class)->observer());
            self::assertCount(1, $application->container->get(ProfileStore::class)->history());
            self::assertSame(200, $application->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
        } finally {
            $application->close();
        }
    }

    public function testOmittingYamlProviderDisablesProfiler(): void
    {
        file_put_contents($this->app()->root . '/app/Config/Providers.yaml', "module: providers\nconfig:\n  providers: []\n");
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/1'));
        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-Lemonade-Profiler'));
        self::assertFalse($this->app()->container->isBound(ProfilerMiddleware::class));
        self::assertDirectoryDoesNotExist($this->app()->root . '/storage/writable/profiler');
        self::assertSame(404, $this->app()->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
    }

    public function testMissingYamlProviderIsAConfigurationErrorEvenForHealth(): void
    {
        file_put_contents($this->app()->root . '/app/Config/Providers.yaml', <<<'YAML'
module: providers
config:
  providers:
    - Missing\OptionalPackage\ServiceProvider
YAML);
        foreach (['/page/1', '/api/framework/health'] as $path) {
            self::assertSame(500, $this->app()->kernel->run(new ServerRequest('GET', $path))->getStatusCode());
        }
        self::assertNull($this->app()->container->get(HttpInstrumentation::class)->observer());
    }

    public function testExplicitEarlyFactoryStoresBootstrapFailureBeforeFilesystemRegistration(): void
    {
        $application = new TestApplication(earlyObserver: true);
        try {
            file_put_contents($application->root . '/app/Config/Providers.yaml', <<<'YAML'
module: providers
config:
  providers:
    - Missing\OptionalPackage\ServiceProvider
YAML);

            $response = $application->kernel->run(new ServerRequest('GET', '/page/1'));
            self::assertSame(500, $response->getStatusCode());
            self::assertTrue($response->hasHeader('X-Lemonade-Profiler'));
            self::assertTrue($response->hasHeader('X-Lemonade-Profiler-Metrics'));
            self::assertFalse($application->container->isBound(ProfileStore::class));
            $profiles = glob($application->root . '/storage/writable/profiler/profiles/*.ldjson');
            self::assertIsArray($profiles);
            self::assertCount(1, $profiles);
            $json = file_get_contents($profiles[0]);
            self::assertIsString($json);
            self::assertSame(500, json_decode($json, true, 32, JSON_THROW_ON_ERROR)['status']);
            self::assertNull($application->container->get(HttpInstrumentation::class)->observer());
        } finally {
            $application->close();
        }
    }

    public function testExplicitEarlyFactoryStillCapturesConfigurationExactlyOnce(): void
    {
        $application = new TestApplication(earlyObserver: true);
        try {
            self::assertSame(200, $application->kernel->run(new ServerRequest('GET', '/page/1'))->getStatusCode());
            $store = $application->container->get(ProfileStore::class);
            $summaries = $store->history();
            self::assertCount(1, $summaries);
            $profile = $store->find($summaries[0]->getId());
            self::assertNotNull($profile);
            $storedProfile = ProfileStorageCodec::toArray($profile);
            self::assertSame(2, $storedProfile['sql_count']);
            self::assertContains('configuration_loaded', array_column($storedProfile['marks'], 'name'));
        } finally {
            $application->close();
        }
    }

    public function testDisabledProfilerHasNoObserverQueryTracingHeadersToolbarOrEndpoints(): void
    {
        foreach ([Environment::Development, Environment::Production] as $environment) {
            foreach ([false, true] as $debug) {
                foreach ([false, true] as $earlyObserver) {
                    $application = new TestApplication($environment, new ProfilerConfig(enabled: false), $debug, $earlyObserver);
                    try {
                        $response = $application->kernel->run(new ServerRequest('GET', '/page/1'));
                        self::assertSame(200, $response->getStatusCode());
                        self::assertFalse($application->container->isBound(ProfilerMiddleware::class));
                        self::assertFalse($response->hasHeader('X-Lemonade-Profiler'));
                        self::assertFalse($response->hasHeader('X-Lemonade-Profiler-Metrics'));
                        self::assertStringNotContainsString('data-lemonade-profile=', (string) $response->getBody());
                        self::assertFalse($application->container->isBound(ProfileStore::class));
                        self::assertDirectoryDoesNotExist($application->root . '/storage/writable/profiler');
                        self::assertSame(404, $application->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
                        self::assertNull($application->container->get(HttpInstrumentation::class)->observer());
                    } finally {
                        $application->close();
                    }
                }
            }
        }
    }

    public function testProfilerDependencyFailurePreservesApplicationResponses(): void
    {
        file_put_contents($this->app()->root . '/app/Config/Providers.yaml', <<<'PROVIDERS'
module: providers
config:
  providers:
    - Lemonade\Profiler\ProfilerServiceProvider
    - Lemonade\Profiler\Tests\ProfilerUnavailableStoreProvider
PROVIDERS);
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/1'));
        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-Lemonade-Profiler'));
        self::assertSame(503, $this->app()->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
        self::assertNull($this->app()->container->get(HttpInstrumentation::class)->observer());
    }

    public function testStorageFailurePreservesTheApplicationResponse(): void
    {
        mkdir($this->app()->root . '/storage/writable', 0700, true);
        file_put_contents($this->app()->root . '/storage/writable/profiler', 'occupied');
        $response = $this->app()->kernel->run(new ServerRequest('GET', '/page/1'));
        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-Lemonade-Profiler'));
        self::assertSame(503, $this->app()->kernel->run(new ServerRequest('GET', '/_lemonade/profiler'))->getStatusCode());
    }
}

final readonly class ProfilerLateSqlMiddleware implements \Psr\Http\Server\MiddlewareInterface
{
    public function __construct(private \Lemonade\Framework\Database\Connection\ConnectionInterface $connection) {}

    public function process(\Psr\Http\Message\ServerRequestInterface $request, \Psr\Http\Server\RequestHandlerInterface $handler): \Psr\Http\Message\ResponseInterface
    {
        $response = $handler->handle($request);
        $this->connection->select('SELECT 42');
        return $response;
    }
}

final class ProfilerBootstrapSqlProvider implements \Lemonade\Framework\Core\BootableServiceProviderInterface
{
    public function boot(\Lemonade\Framework\Container\ContainerInterface $container): void
    {
        $container->get(\Lemonade\Framework\Database\Connection\ConnectionInterface::class)->select('SELECT 21');
    }
}

final class ProfilerUnavailableStoreProvider implements \Lemonade\Framework\Core\ServiceProviderInterface
{
    public function register(\Lemonade\Framework\Container\ContainerBuilderInterface $container): void
    {
        $container->singleton(ProfileStore::class, static function (): never {
            throw new \RuntimeException('private storage initialization failure');
        });
    }
}
