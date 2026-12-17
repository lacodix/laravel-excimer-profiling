<?php

declare(strict_types=1);

namespace Lacodix\LaravelExcimerProfiling\Tests;

use Illuminate\Console\Application as Artisan;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;

    private string $fixturePath;

    /**
     * @param list<string> $trustedProxies
     * @param class-string<TrustProxies>|null $proxyMiddleware
     */
    protected function bootApplication(
        ?bool $enabled = null,
        array $trustedProxies = [],
        bool $resolveHttpKernelFirst = false,
        ?string $proxyMiddleware = TrustProxies::class,
    ): void {
        $this->fixturePath = sys_get_temp_dir() . '/laravel-excimer-test-' . bin2hex(random_bytes(12));
        $files = new Filesystem;
        $files->makeDirectory($this->fixturePath, 0700);
        $files->makeDirectory($this->fixturePath . '/bootstrap/cache', recursive: true);
        $files->makeDirectory($this->fixturePath . '/vendor/composer', recursive: true);

        // The root package appears as an installed dependency in the fixture application.
        $files->put($this->fixturePath . '/vendor/composer/installed.json', '{"packages":[' . $files->get(dirname(__DIR__) . '/composer.json') . ']}');

        $this->app = Application::configure($this->fixturePath)
            ->withMiddleware(static function (Middleware $middleware) use ($trustedProxies, $proxyMiddleware): void {
                $middleware->trustProxies(at: $trustedProxies);
                if ($proxyMiddleware === null) {
                    $middleware->remove(TrustProxies::class);
                } elseif ($proxyMiddleware !== TrustProxies::class) {
                    $middleware->replace(TrustProxies::class, $proxyMiddleware);
                }
            })
            ->withExceptions()
            ->create();
        $this->app->make(PackageManifest::class)->vendorPath = $this->fixturePath . '/vendor';
        $this->app->loadEnvironmentFrom('no-test-environment-file');
        $this->app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($enabled): void {
            $app['config']->set('cache.default', 'array');
            $app['config']->set('logging.default', 'null');
            $app['config']->set('app.maintenance.driver', 'file');

            if ($enabled !== null) {
                $app['config']->set('excimer-profiling.enabled', $enabled);
            }
        });

        if ($resolveHttpKernelFirst) {
            $this->request('/');
        } else {
            $this->consoleKernel()->bootstrap();
        }
    }

    protected function consoleKernel(): ConsoleKernel
    {
        $kernel = $this->app->make(ConsoleKernelContract::class);
        self::assertInstanceOf(ConsoleKernel::class, $kernel);

        return $kernel;
    }

    protected function httpKernel(): HttpKernel
    {
        $kernel = $this->app->make(HttpKernelContract::class);
        self::assertInstanceOf(HttpKernel::class, $kernel);

        return $kernel;
    }

    /** @param array<string, string|bool|null> $scope */
    protected function grant(array $scope, ?string $expectedOutput = null): string
    {
        $kernel = $this->consoleKernel();
        self::assertSame(Command::SUCCESS, $kernel->call('profiling:excimer', $scope));
        $output = $kernel->output();
        if ($expectedOutput !== null) {
            self::assertStringContainsString($expectedOutput, $output);
        }
        self::assertSame(1, preg_match('/Run: ([a-f0-9-]+)/', $output, $matches));
        self::assertTrue(Str::isUuid($matches[1]));

        return $matches[1];
    }

    /** @param array<string, string|bool|null> $scope */
    protected function revoke(array $scope): void
    {
        self::assertSame(Command::SUCCESS, $this->consoleKernel()->call('profiling:excimer', $scope + ['--off' => true]));
    }

    protected function request(
        string $uri,
        string $address = '192.0.2.23',
        ?string $forwardedFor = null,
        string $method = 'GET',
    ): Response {
        $server = ['REMOTE_ADDR' => $address, 'HTTP_ACCEPT' => 'application/json'];
        if ($forwardedFor !== null) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwardedFor;
        }

        $request = Request::create($uri, $method, server: $server);
        $kernel = $this->httpKernel();
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    protected function tearDown(): void
    {
        Artisan::forgetBootstrappers();
        Carbon::setTestNow();
        TrustProxies::flushState();
        Request::setTrustedProxies([], 0);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        if (isset($this->app)) {
            $this->app->flush();
        }
        if (isset($this->fixturePath)) {
            (new Filesystem)->deleteDirectory($this->fixturePath);
        }

        HandleExceptions::flushState($this);
        parent::tearDown();
    }
}
