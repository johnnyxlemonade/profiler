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

use Lemonade\Framework\Container\ScopeKind;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Capture\Query\SqlFingerprintNormalizer;
use Lemonade\Profiler\Http\ProfilerMiddleware;
use Lemonade\Profiler\Http\ProfilerRequestHandler;
use Lemonade\Profiler\Http\ProfilerResponseDecorator;
use Lemonade\Profiler\Presentation\Asset\ProfilerAssets;
use Lemonade\Profiler\Presentation\ProfilerUi;
use Lemonade\Profiler\Presentation\Timeline\ProfilerTimeline;
use Lemonade\Profiler\ProfilerConfig;
use Lemonade\Profiler\Storage\ProfileStore;
use Lemonade\Profiler\Tests\Support\TestApplication;
use PHPUnit\Framework\TestCase;

final class ServiceProviderTest extends TestCase
{
    public function testStatelessServicesUseImplicitTransientAutowiring(): void
    {
        $app = new TestApplication();
        try {
            $app->kernel->bootstrap();
            foreach ([
                ProfilerAssets::class, ProfilerTimeline::class, ProfilerUi::class,
                ProfilerRequestHandler::class, ProfilerResponseDecorator::class,
                SqlFingerprintNormalizer::class, ProfilerConfig::class,
            ] as $service) {
                self::assertFalse($app->container->isBound($service), $service);
                $first = $app->container->get($service);
                self::assertInstanceOf($service, $first);
                self::assertNotSame($first, $app->container->get($service));
            }
            self::assertNotSame($app->container->get(ProfileStore::class), $app->container->get(ProfileStore::class));
        } finally {
            $app->close();
        }
    }

    public function testOnlyCaptureStateRequiresRequestIdentity(): void
    {
        $app = new TestApplication();
        try {
            $app->kernel->bootstrap();
            $first = $app->container->beginScope(ScopeKind::Request);
            $second = $app->container->beginScope(ScopeKind::Request);
            try {
                $context = $first->get(ProfileContext::class);
                self::assertSame($context, $first->get(ProfileContext::class));
                self::assertNotSame($context, $second->get(ProfileContext::class));
                self::assertNotSame($first->get(ProfilerMiddleware::class), $first->get(ProfilerMiddleware::class));
                // Without an active observer, a scoped context must remain inert.
                self::assertNull($context->beginRendering('unobserved'));
            } finally {
                $first->close();
                $second->close();
            }
        } finally {
            $app->close();
        }
    }

    public function testApplicationBindingsAreNotReplacedByRedundantDefaults(): void
    {
        $config = new ProfilerConfig(maxQueries: 3);
        $app = new TestApplication(config: $config);
        try {
            $ui = new ProfilerUi(new ProfilerTimeline());
            $fingerprintNormalizer = new SqlFingerprintNormalizer();
            $app->container->instance(ProfilerUi::class, $ui);
            $app->container->instance(SqlFingerprintNormalizer::class, $fingerprintNormalizer);
            $app->kernel->bootstrap();
            self::assertSame($config, $app->container->get(ProfilerConfig::class));
            self::assertSame($ui, $app->container->get(ProfilerUi::class));
            self::assertSame($fingerprintNormalizer, $app->container->get(SqlFingerprintNormalizer::class));
        } finally {
            $app->close();
        }
    }
}
