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

namespace Lemonade\Profiler;

use Lemonade\Framework\Container\ContainerInterface;
use Lemonade\Framework\Core\Context\ApplicationContext;
use Lemonade\Framework\Filesystem\Contract\DirectoryManagerInterface;
use Lemonade\Framework\Filesystem\Contract\FileManagerInterface;
use Lemonade\Framework\Filesystem\Contract\LockManagerInterface;
use Lemonade\Framework\Filesystem\Manager\DirectoryManager;
use Lemonade\Framework\Filesystem\Manager\FileManager;
use Lemonade\Framework\Filesystem\Manager\LockManager;
use Lemonade\Framework\Observability\Http\HttpDiagnosticsObserverInterface;
use Lemonade\Framework\Observability\Http\Internal\HttpInstrumentation;
use Lemonade\Framework\Session\Config\SessionConfig;
use Lemonade\Framework\Session\Contract\SessionInterface;
use Lemonade\Framework\View\ViewRendererInterface;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Capture\ProfilerCapture;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\History\ProfileHistoryPaginator;
use Lemonade\Profiler\Http\ProfilerMiddleware;
use Lemonade\Profiler\Http\ProfilerRequestHandler;
use Lemonade\Profiler\Http\ProfilerResponseDecorator;
use Lemonade\Profiler\Presentation\ProfiledViewRenderer;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\Storage\Environment\ProfileEnvironmentStore;
use Lemonade\Profiler\Storage\History\ProfileHistoryManifest;
use Lemonade\Profiler\Storage\ProfileStorageDirectory;
use Lemonade\Profiler\Storage\ProfileStore;
use Lemonade\Profiler\Storage\Segment\ProfileSegmentStore;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Constructs profiler services for regular and bootstrap-safe container states
 */
final readonly class ProfilerServiceFactory
{
    /**
     * Receives the immutable application paths needed before bootstrap completes
     */
    public function __construct(
        private ApplicationContext $application,
    ) {}

    /**
     * Creates capture before bootstrap when enabled and outside profiler URLs
     */
    public function createCapture(
        ContainerInterface $container,
        ServerRequestInterface $request,
        int|float $startedNs,
    ): ?HttpDiagnosticsObserverInterface {
        $config = $container->get(ProfilerConfig::class);

        if (!$config->enabled() || self::isProfilerPath($request->getUri()->getPath())) {
            return null;
        }

        $context = new ProfileContext(
            config: $config,
            fingerprintNormalizer: $container->get(SqlFingerprintNormalizer::class),
            startedNs: $startedNs,
        );

        return new ProfilerCapture(
            context: $context,
            store: fn(): ProfileStore => $this->resolveStore($container, $config),
            decorator: static fn(): ProfilerResponseDecorator => self::resolveDecorator($container, $config),
            environment: $this->application->environment()->value,
            applicationRoot: $this->application->basePath(),
        );
    }

    /**
     * Resolves request capture created before or during provider registration
     */
    public function makeProfileContext(ContainerInterface $container): ProfileContext
    {
        $capture = $container->get(HttpInstrumentation::class)->observer();

        if ($capture instanceof ProfilerCapture) {
            return $capture->context();
        }

        return new ProfileContext(
            config: $container->get(ProfilerConfig::class),
            fingerprintNormalizer: $container->get(SqlFingerprintNormalizer::class),
        );
    }

    /**
     * Creates profiler middleware with lazy endpoint and session capture callbacks
     */
    public function makeMiddleware(ContainerInterface $container): ProfilerMiddleware
    {
        return new ProfilerMiddleware(
            config: $container->get(ProfilerConfig::class),
            profiler: static fn(): ProfilerRequestHandler => $container->get(ProfilerRequestHandler::class),
            captureSession: static function () use ($container): void {
                $sessionConfig = $container->has(SessionConfig::class)
                    ? $container->get(SessionConfig::class)
                    : null;

                $container->get(ProfileContext::class)->captureSession($sessionConfig);
            },
        );
    }

    /**
     * Shares an already resolved session with request capture
     */
    public function observeSession(ContainerInterface $container, mixed $inner): SessionInterface
    {
        if (!$inner instanceof SessionInterface) {
            throw new LogicException('Session decoration requires SessionInterface.');
        }

        $container->get(ProfileContext::class)->observeSession($inner);

        return $inner;
    }

    /**
     * Creates private profile storage from framework filesystem capabilities
     */
    public function makeStore(ContainerInterface $container): ProfileStore
    {
        $application = $container->get(ApplicationContext::class);

        return self::createStore(
            directory: $application->resolveWritablePath('profiler'),
            publicRoot: $application->publicPath(),
            config: $container->get(ProfilerConfig::class),
            directories: $container->get(DirectoryManagerInterface::class),
            files: $container->get(FileManagerInterface::class),
            locks: $container->get(LockManagerInterface::class),
        );
    }

    /**
     * Decorates the application renderer with request-local timing capture
     */
    public function decorateRenderer(ContainerInterface $container, mixed $inner): ViewRendererInterface
    {
        if (!$inner instanceof ViewRendererInterface) {
            throw new LogicException('Renderer decoration requires ViewRendererInterface.');
        }

        return new ProfiledViewRenderer(
            inner: $inner,
            context: $container->get(ProfileContext::class),
        );
    }

    /**
     * Reports whether a request targets the profiler itself
     */
    private static function isProfilerPath(string $path): bool
    {
        return $path === ProfilerConfig::CONFIG_PREFIX
            || str_starts_with($path, ProfilerConfig::CONFIG_PREFIX . '/');
    }

    /**
     * Resolves regular or bootstrap-safe private profile storage
     */
    private function resolveStore(ContainerInterface $container, ProfilerConfig $config): ProfileStore
    {
        if ($container->has(ProfileStore::class)) {
            return $container->get(ProfileStore::class);
        }

        $directories = $container->get(DirectoryManager::class);

        return self::createStore(
            directory: $this->application->resolveWritablePath('profiler'),
            publicRoot: $this->application->publicPath(),
            config: $config,
            directories: $directories,
            files: $container->get(FileManager::class),
            locks: new LockManager($directories),
        );
    }

    /**
     * Assembles profile history, segmented details and shared environment storage
     */
    private static function createStore(
        string $directory,
        string $publicRoot,
        ProfilerConfig $config,
        DirectoryManagerInterface $directories,
        FileManagerInterface $files,
        LockManagerInterface $locks,
    ): ProfileStore {
        $storageDirectory = new ProfileStorageDirectory(
            directory: $directory,
            publicRoot: $publicRoot,
            directories: $directories,
        );

        return new ProfileStore(
            config: $config,
            locks: $locks,
            storageDirectory: $storageDirectory,
            profileSegments: new ProfileSegmentStore(
                directory: $storageDirectory->getProfileDirectory(),
                maxProfileBytes: $config->maxProfileBytes(),
                directories: $directories,
                files: $files,
            ),
            environmentStore: new ProfileEnvironmentStore(
                directory: $storageDirectory->getEnvironmentDirectory(),
                maxSnapshotBytes: $config->maxProfileBytes(),
                directories: $directories,
                files: $files,
            ),
            historyManifest: new ProfileHistoryManifest(
                filename: $storageDirectory->getHistoryFilename(),
                maxSummaries: $config->maxProfiles(),
                directories: $directories,
                files: $files,
            ),
            historyPaginator: new ProfileHistoryPaginator(),
        );
    }

    /**
     * Resolves regular or bootstrap-safe response decoration
     */
    private static function resolveDecorator(
        ContainerInterface $container,
        ProfilerConfig $config,
    ): ProfilerResponseDecorator {
        if ($container->has(ProfilerResponseDecorator::class)
            || $container->has(StreamFactoryInterface::class)) {
            return $container->get(ProfilerResponseDecorator::class);
        }

        return new ProfilerResponseDecorator(
            config: $config,
            streams: $container->get(Psr17Factory::class),
            ui: $container->get(ProfilerUi::class),
        );
    }
}
