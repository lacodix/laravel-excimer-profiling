<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Tests;

use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;
use Lacodix\LaravelExcimerProfiling\ExcimerProfilingServiceProvider;
use Lacodix\LaravelExcimerProfiling\Http\Middleware\ExcimerProfiling;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;

final class RegistrationTest extends TestCase
{
    public function test_default_configuration_disables_middleware_and_command(): void
    {
        $this->bootApplication();

        self::assertTrue($this->app->providerIsLoaded(ExcimerProfilingServiceProvider::class));
        self::assertFalse($this->app['config']->get('excimer-profiling.enabled'));
        self::assertNotContains(ExcimerProfiling::class, $this->httpKernel()->getGlobalMiddleware());
        self::assertArrayNotHasKey('profiling:excimer', $this->consoleKernel()->all());
        self::assertSame(
            [$this->app->configPath('excimer-profiling.php')],
            array_values(ServiceProvider::pathsToPublish(ExcimerProfilingServiceProvider::class, 'excimer-profiling-config')),
        );
    }

    #[BackupGlobals(true)]
    #[DataProvider('environmentSettings')]
    public function test_environment_controls_registration_unless_overridden_by_config(string $environmentValue, ?bool $configOverride, bool $enabled): void
    {
        $_SERVER['APP_PROFILING'] = $_ENV['APP_PROFILING'] = $environmentValue;
        $this->bootApplication(enabled: $configOverride);

        self::assertSame($enabled, $this->app['config']->get('excimer-profiling.enabled'));
        self::assertSame($enabled, in_array(ExcimerProfiling::class, $this->httpKernel()->getGlobalMiddleware(), true));
        self::assertSame($enabled, array_key_exists('profiling:excimer', $this->consoleKernel()->all()));
    }

    public static function environmentSettings(): array
    {
        return [
            'environment opts in' => ['true', null, true],
            'environment opts out' => ['false', null, false],
            'configuration opts out despite the environment' => ['true', false, false],
        ];
    }

    /** @param class-string<TrustProxies> $proxyMiddleware */
    #[DataProvider('kernelResolutionOrders')]
    public function test_enabled_configuration_inserts_profiler_right_after_trusted_proxies(bool $resolveHttpKernelFirst, string $proxyMiddleware): void
    {
        $this->bootApplication(enabled: true, resolveHttpKernelFirst: $resolveHttpKernelFirst, proxyMiddleware: $proxyMiddleware);

        $stack = $this->httpKernel()->getGlobalMiddleware();
        $proxyIndex = array_search($proxyMiddleware, $stack, true);
        self::assertIsInt($proxyIndex);
        self::assertSame([$proxyMiddleware, ExcimerProfiling::class, HandleCors::class], array_slice($stack, $proxyIndex, 3));
        self::assertSame(1, array_count_values($stack)[ExcimerProfiling::class]);
        self::assertArrayHasKey('profiling:excimer', $this->consoleKernel()->all());
    }

    public function test_profiler_runs_first_when_the_global_stack_has_no_proxy_middleware(): void
    {
        $this->bootApplication(enabled: true, proxyMiddleware: null);

        self::assertSame(ExcimerProfiling::class, $this->httpKernel()->getGlobalMiddleware()[0]);
    }

    public static function kernelResolutionOrders(): array
    {
        return [
            'default proxy middleware, kernel resolved after providers boot' => [false, TrustProxies::class],
            'default proxy middleware, kernel already resolved' => [true, TrustProxies::class],
            'application proxy middleware, kernel resolved after providers boot' => [false, ApplicationTrustProxies::class],
            'application proxy middleware, kernel already resolved' => [true, ApplicationTrustProxies::class],
        ];
    }
}

final class ApplicationTrustProxies extends TrustProxies {}
