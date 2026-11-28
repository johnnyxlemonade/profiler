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

use Lemonade\Framework\Container\ContainerBuilderInterface;
use Lemonade\Framework\Container\ContainerInterface;
use Lemonade\Framework\Core\BootableServiceProviderInterface;
use Lemonade\Framework\Core\Context\ApplicationContext;
use Lemonade\Framework\Core\ServiceProviderInterface;
use Lemonade\Framework\Http\Middleware\MiddlewareStack;
use Lemonade\Framework\Observability\Http\HttpDiagnosticsObserverFactoryInterface;
use Lemonade\Framework\Observability\Http\HttpDiagnosticsObserverInterface;
use Lemonade\Framework\Session\Contract\SessionInterface;
use Lemonade\Framework\View\ViewRendererInterface;
use Lemonade\Profiler\Capture\ProfileContext;
use Lemonade\Profiler\Http\ProfilerMiddleware;
use Lemonade\Profiler\Storage\ProfileStore;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Registers optional HTTP diagnostics when enabled in the application configuration
 */
final readonly class ProfilerServiceProvider implements ServiceProviderInterface, BootableServiceProviderInterface, HttpDiagnosticsObserverFactoryInterface
{
    private ProfilerServiceFactory $services;

    /**
     * Prepares bootstrap-safe profiler service construction
     */
    public function __construct(ApplicationContext $context)
    {
        $this->services = new ProfilerServiceFactory($context);
    }

    /**
     * Creates the optional early HTTP diagnostics observer
     */
    public function create(
        ContainerInterface $container,
        ServerRequestInterface $request,
        int|float $startedNs,
    ): ?HttpDiagnosticsObserverInterface {
        return $this->services->createCapture($container, $request, $startedNs);
    }

    /**
     * Defines request-local capture and service decorators
     */
    public function register(ContainerBuilderInterface $container): void
    {
        if (!$container->isBound(MiddlewareStack::class)
            || !$container->get(ProfilerConfig::class)->enabled()) {
            return;
        }

        $container->scoped(ProfileContext::class, $this->services->makeProfileContext(...));
        $container->transient(ProfilerMiddleware::class, $this->services->makeMiddleware(...));
        $container->decorate(SessionInterface::class, $this->services->observeSession(...));
        $container->transient(ProfileStore::class, $this->services->makeStore(...));
        $container->decorate(ViewRendererInterface::class, $this->services->decorateRenderer(...));
    }

    /**
     * Prepends profiler middleware after provider registration
     */
    public function boot(ContainerInterface $container): void
    {
        if (!$container->has(MiddlewareStack::class)
            || !$container->get(ProfilerConfig::class)->enabled()) {
            return;
        }

        $middleware = $container->get(MiddlewareStack::class);
        $middleware->remove(ProfilerMiddleware::class)->prepend(ProfilerMiddleware::class);
    }
}
